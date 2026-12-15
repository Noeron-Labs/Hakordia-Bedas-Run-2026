local active, waiting, seen, seq, nextEntry, ready, bindings, positions, retained, availability, capacity, cooldowns, settling, boundAt = unpack(KEYS)
-- Keep old FPM requests compatible during a graceful rollout.
local function key(value, suffix) return value or string.gsub(active, 'active$', suffix) end
positions, retained = key(positions, 'positions'), key(retained, 'retained')
availability, capacity = key(availability, 'availability'), key(capacity, 'capacity')
cooldowns, settling = key(cooldowns, 'cooldowns'), key(settling, 'settling')
boundAt = key(boundAt, 'bound_at')
local t = redis.call('TIME')
local now = tonumber(t[1]) * 1000 + math.floor(tonumber(t[2]) / 1000)
local action, id = ARGV[1], ARGV[2]
if redis.call('EXISTS', ready) == 0 then return {'paused', 0, 0} end
for _, expired in ipairs(redis.call('ZRANGEBYSCORE', active, '-inf', now)) do
    redis.call('HDEL', bindings, expired)
    redis.call('HDEL', boundAt, expired)
end
redis.call('ZREMRANGEBYSCORE', active, '-inf', now)
local raw = redis.call('GET', capacity)
local snapshot = raw and cjson.decode(raw) or nil
if action == 'release' then
    if redis.call('HGET', bindings, id) ~= ARGV[3] then return {'ignored', 0, 0} end
    -- A fast submission may finish before its hold appears in the five-second snapshot.
    if not snapshot or not snapshot.holds[ARGV[3]] then redis.call('ZADD', settling, now, ARGV[3]) end
    redis.call('ZREM', active, id)
    redis.call('HDEL', bindings, id)
    redis.call('HDEL', boundAt, id)
    redis.call('ZREM', cooldowns, id)
    return {'released', 0, 0}
end
local expiry = tonumber(redis.call('ZSCORE', active, id) or '0')
if action == 'protect' then
    if tonumber(ARGV[3]) > now then
        expiry = math.max(expiry, tonumber(ARGV[3]))
        redis.call('ZREM', active, 'hold:' .. ARGV[4])
        redis.call('HDEL', boundAt, 'hold:' .. ARGV[4])
        redis.call('ZADD', active, expiry, id)
        if redis.call('HGET', bindings, id) ~= ARGV[4] then redis.call('HDEL', boundAt, id) end
        redis.call('HSETNX', boundAt, id, now)
        redis.call('HSET', bindings, id, ARGV[4])
    end
    return {'protected', expiry, 0}
end
local resumeMs = tonumber(ARGV[8]) or 1800000
local retryMs = tonumber(ARGV[9]) or 52500
local retryAt = tonumber(redis.call('ZSCORE', cooldowns, id) or '0')
if action == 'resume' and retryAt <= now - resumeMs and expiry <= now and not redis.call('ZSCORE', waiting, id) then return {'idle', 0, 0} end
local function outside()
    if retryAt <= now then
        for _, old in ipairs(redis.call('ZRANGEBYSCORE', cooldowns, '-inf', now - resumeMs, 'LIMIT', 0, 500)) do redis.call('ZREM', cooldowns, old) end
        if not redis.call('ZSCORE', cooldowns, id) and redis.call('ZCARD', cooldowns) >= (tonumber(ARGV[7]) or 20000) then return {'paused', 0, 0} end
        retryAt = now + retryMs
        redis.call('ZADD', cooldowns, retryAt, id)
        redis.call('EXPIRE', cooldowns, math.ceil(resumeMs / 1000) + 60)
    end
    return {'full', retryAt, 0, now}
end
-- Owned reservations continue even when new registration is full or status is stale.
if expiry > now and redis.call('HGET', bindings, id) then return {'admitted', expiry, 0} end
local state = redis.call('GET', availability)
if not state or not snapshot then return {'paused', 0, 0} end
if state ~= 'open' then
    if state == 'held' and action ~= 'authorize' then return outside() end
    if action ~= 'authorize' then redis.call('ZREM', cooldowns, id) end
    return {state, 0, 0}
end
if action == 'authorize' then
    if expiry > now then
        expiry = math.max(expiry, now + 45000)
        redis.call('ZADD', active, expiry, id)
        return {'admitted', expiry, 0}
    end
    return {'waiting', 0, 0}
end
if expiry <= now and not redis.call('ZSCORE', waiting, id) and retryAt > now then return outside() end
local limit, entryMs, waitingMs, maxWaiting = tonumber(ARGV[3]), tonumber(ARGV[5]), tonumber(ARGV[6]), tonumber(ARGV[7])
if redis.call('EXISTS', positions) == 0 then
    local previous = redis.call('ZRANGE', waiting, 0, -1, 'WITHSCORES')
    for i = 1, #previous, 2 do
        redis.call('HSET', positions, previous[i], previous[i + 1])
        redis.call('ZADD', retained, now + resumeMs, previous[i])
    end
end
for _, member in ipairs(redis.call('ZRANGEBYSCORE', retained, '-inf', now, 'LIMIT', 0, 500)) do
    redis.call('ZREM', waiting, member)
    redis.call('ZREM', seen, member)
    redis.call('HDEL', positions, member)
    redis.call('ZREM', retained, member)
end
for _, member in ipairs(redis.call('ZRANGEBYSCORE', seen, '-inf', now, 'LIMIT', 0, 500)) do
    redis.call('ZREM', waiting, member)
    redis.call('ZREM', seen, member)
end
for _, member in ipairs(redis.call('ZRANGEBYSCORE', cooldowns, '-inf', now - resumeMs, 'LIMIT', 0, 500)) do redis.call('ZREM', cooldowns, member) end
redis.call('ZREMRANGEBYSCORE', settling, '-inf', '(' .. tostring(snapshot.at))
local matched = 0
local held = 0
for _ in pairs(snapshot.holds) do held = held + 1 end
local bound = redis.call('HGETALL', bindings)
local reservations = {}
for i = 1, #bound, 2 do reservations[bound[i]] = bound[i + 1] end
for _, member in ipairs(redis.call('ZRANGE', active, 0, -1)) do
    local reservation = reservations[member] or (string.sub(member, 1, 5) == 'hold:' and string.sub(member, 6))
    if reservation then
        if snapshot.holds[reservation] then
            matched = matched + 1
        else
            -- Only a snapshot begun after binding can prove that its reservation ended.
            redis.call('HSETNX', boundAt, member, now)
            if tonumber(redis.call('HGET', boundAt, member)) < tonumber(snapshot.at) then
                redis.call('ZREM', active, member)
                redis.call('HDEL', bindings, member)
                redis.call('HDEL', boundAt, member)
            end
        end
    end
end
-- PostgreSQL already subtracts these held reservations; only count unused permits once.
local budget = math.min(maxWaiting, math.max(0, tonumber(snapshot.remaining) + matched - redis.call('ZCARD', active) - redis.call('ZCARD', settling)))
for _, member in ipairs(redis.call('ZRANGE', waiting, budget, -1)) do
    redis.call('ZREM', waiting, member)
    redis.call('ZREM', seen, member)
end
expiry = tonumber(redis.call('ZSCORE', active, id) or '0')
local outsideFull = false
if action ~= 'fill' and expiry <= now then
    if not redis.call('ZSCORE', waiting, id) and redis.call('ZCARD', waiting) >= budget then
        outsideFull = true
    else
        if tonumber(redis.call('ZSCORE', retained, id) or '0') <= now then redis.call('HDEL', positions, id) end
        local order = redis.call('HGET', positions, id)
        if not order then
            if redis.call('HLEN', positions) >= maxWaiting then return outside() end
            order = redis.call('INCR', seq)
            redis.call('HSET', positions, id, order)
        end
        redis.call('ZADD', waiting, order, id)
        redis.call('ZADD', seen, now + waitingMs, id)
        redis.call('ZADD', retained, now + resumeMs, id)
    end
end
local space = limit - redis.call('ZCARD', active) - held + matched
if space > 0 and budget > 0 then
    local take = math.min(space, budget)
    local promoted = 0
    for _, member in ipairs(redis.call('ZRANGE', waiting, 0, take + 499)) do
        local alive = tonumber(redis.call('ZSCORE', seen, member) or '0') > now
        redis.call('ZREM', waiting, member)
        redis.call('ZREM', seen, member)
        if alive then
            redis.call('HDEL', positions, member)
            redis.call('ZREM', retained, member)
            redis.call('ZADD', active, now + entryMs, member)
            promoted = promoted + 1
            if promoted >= take then break end
        end
    end
end
if action == 'fill' then return {'filled', 0, 0} end
if outsideFull then return outside() end
expiry = tonumber(redis.call('ZSCORE', active, id) or '0')
if expiry > now then return {'admitted', expiry, 0} end
local rank = redis.call('ZRANK', waiting, id)
return {'waiting', 0, rank and rank + 1 or 0}
