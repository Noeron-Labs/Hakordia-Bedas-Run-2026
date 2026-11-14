<?php

return [
    'date' => '2026-12-12',
    'hero_video_enabled' => env('HERO_VIDEO_ENABLED', true),
    'nik_hmac_key' => env('NIK_HMAC_KEY'),
    'turnstile_site_key' => env('TURNSTILE_SITE_KEY'),
    'turnstile_secret_key' => env('TURNSTILE_SECRET_KEY'),
    'turnstile_hostname' => env('TURNSTILE_HOSTNAME'),
    'turnstile_local_bypass' => env('TURNSTILE_LOCAL_BYPASS', false),
    'consent_version' => '2026-11-01',
    'consent' => [
        'Data yang saya isi dalam formulir ini adalah benar.',
        'Saya dalam kondisi sehat dan sanggup mengikuti kegiatan HAKORDIA BEDAS RUN 2026.',
        'Saya bersedia mengikuti seluruh ketentuan dan tata tertib yang ditetapkan panitia.',
        'Saya bertanggung jawab penuh atas kesehatan dan keselamatan diri saya sendiri selama perjalanan menuju lokasi dan setelah keikutsertaan dalam kegiatan ini.',
        'Saya akan segera mengundurkan diri dari perlombaan jika kondisi fisik saya memburuk atau jika saya merasa tidak mampu melanjutkan.',
        'Saya menyetujui dan bertanggung jawab atas semua biaya perawatan medis yang mungkin saya terima sebelum, selama atau setelah perlombaan termasuk evakuasi darurat, dan saya melepaskan pihak penyelenggara dari tanggung jawab finansial atas perawatan medis tersebut.',
        'Dengan demikian, saya menyatakan bahwa segala akibat yang terjadi terhadap diri saya selama kegiatan berlangsung sepenuhnya menjadi tanggung jawab saya pribadi, dan tidak menjadi tanggung jawab panitia penyelenggara, sponsor, maupun pihak lain yang terlibat dalam kegiatan ini.',
    ],
];
