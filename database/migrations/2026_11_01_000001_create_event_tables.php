<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('race_pack');
            $t->boolean('active')->default(true);
        });
        Schema::create('event_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('reservation_minutes')->default(10);
            $t->text('announcement')->nullable();
            $t->text('contact')->nullable();
            $t->text('race_pack_info')->nullable();
            $t->json('jersey_sizes')->default('[]');
            $t->json('faqs')->default('[]');
            $t->timestampsTz();
        });
        DB::table('event_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('institutions', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('prefix', 8)->unique();
            $t->unsignedInteger('last_bib')->default(0);
            $t->boolean('active')->default(true);
            $t->timestampsTz();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestampsTz();
        });
        Schema::create('participant_types', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->json('activity_ids');
            $t->boolean('active')->default(true);
            $t->timestampsTz();
        });
        foreach (['BEDAS RUN 5K', 'INCLUSIVE RUN 2K', 'INTEGRITY PARADE'] as $i => $name) {
            DB::table('activities')->insert(['id' => $i + 1, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['General Participant' => [1], 'ASN Kabupaten Bandung' => [1, 3], 'Inclusive Participant' => [2], 'Companion Participant' => [2]] as $name => $ids) {
            DB::table('participant_types')->insert(['name' => $name, 'activity_ids' => json_encode($ids), 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('status')->default('draft');
            $t->timestampTz('opens_at');
            $t->timestampTz('closes_at');
            $t->timestampsTz();
        });
        Schema::create('allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained();
            $t->foreignId('activity_id')->constrained();
            $t->foreignId('participant_type_id')->constrained();
            $t->string('lane')->default('public');
            $t->unsignedInteger('quota');
            $t->timestampsTz();
            $t->unique(['batch_id', 'activity_id', 'participant_type_id', 'lane']);
        });
        Schema::create('identities', function (Blueprint $t) {
            $t->id();
            $t->char('nik_hmac', 64)->unique();
            $t->text('nik');
            $t->timestampsTz();
        });
        Schema::create('reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('identity_id')->constrained();
            $t->foreignId('allocation_id')->constrained();
            $t->foreignId('institution_id')->constrained();
            $t->char('owner_hash', 64);
            $t->text('whatsapp');
            $t->string('status')->default('held');
            $t->unsignedInteger('duration_minutes');
            $t->timestampTz('expires_at')->index();
            $t->timestampsTz();
            $t->index(['allocation_id', 'status', 'expires_at']);
            $t->index(['institution_id', 'status', 'expires_at']);
        });
        DB::statement("CREATE UNIQUE INDEX one_held_identity ON reservations(identity_id) WHERE status = 'held'");
        Schema::create('tickets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('identity_id')->unique()->constrained();
            $t->foreignUuid('reservation_id')->unique()->constrained();
            $t->foreignId('institution_id')->constrained();
            $t->foreignId('allocation_id')->constrained();
            $t->string('bib', 16)->unique();
            $t->string('name');
            $t->text('private_data');
            $t->string('jersey_size', 24);
            $t->string('status')->default('valid');
            $t->char('access_hash', 64)->unique();
            $t->text('access_token');
            $t->char('qr_hash', 64)->unique();
            $t->text('qr_token');
            $t->timestampTz('consented_at');
            $t->string('consent_version');
            $t->timestampsTz();
        });
        Schema::create('pickups', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('ticket_id')->unique()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->timestampTz('collected_at');
            $t->timestampTz('revoked_at')->nullable();
            $t->timestampsTz();
        });
        Schema::create('audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action');
            $t->string('subject');
            $t->text('reason')->nullable();
            $t->timestampTz('created_at')->useCurrent();
        });
        Schema::create('booths', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->char('display_hash', 64)->unique();
            $t->text('display_token');
            $t->foreignUuid('current_ticket_id')->nullable()->constrained('tickets');
            $t->timestampsTz();
        });
        Schema::create('booth_entries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('booth_id')->constrained();
            $t->foreignUuid('ticket_id')->constrained();
            $t->uuid('request_key');
            $t->string('status')->default('queued');
            $t->timestampsTz();
            $t->unique(['booth_id', 'request_key']);
        });
        DB::statement("CREATE UNIQUE INDEX one_pending_booth_ticket ON booth_entries(booth_id,ticket_id) WHERE status IN ('queued','showing')");
        Schema::create('invitations', function (Blueprint $t) {
            $t->id();
            $t->char('token_hash', 64)->unique();
            $t->foreignId('institution_id')->nullable()->constrained();
            $t->unsignedInteger('max_uses');
            $t->timestampTz('expires_at');
            $t->timestampsTz();
        });
        DB::statement('ALTER TABLE institutions ADD CONSTRAINT bib_range CHECK (last_bib BETWEEN 0 AND 999)');
        DB::statement('ALTER TABLE allocations ADD CONSTRAINT quota_positive CHECK (quota >= 0)');
        DB::statement('ALTER TABLE batches ADD CONSTRAINT valid_schedule CHECK (closes_at > opens_at)');
    }

    public function down(): void
    {
        foreach (['invitations', 'booth_entries', 'booths', 'audits', 'pickups', 'tickets', 'reservations', 'identities', 'allocations', 'batches', 'participant_types', 'activities', 'institutions', 'event_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'active']));
    }
};
