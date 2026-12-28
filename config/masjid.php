<?php

return [
    'default_locale' => env('MASJID_DEFAULT_LOCALE', 'id'),
    'supported_locales' => ['id', 'en'],
    'default_timezone' => env('MASJID_DEFAULT_TIMEZONE', 'Asia/Jakarta'),
    'app_version' => env('MASJID_APP_VERSION', '1.0.0'),
    'schema_version' => 1,
    'supported_min_tv_version' => env('MASJID_MIN_TV_VERSION', '1.0.0'),

    'khgt' => [
        'base_url' => env('KHGT_API_BASE_URL', 'https://api-khgt.muhammadiyah.or.id'),
        'default_location_name' => env('KHGT_DEFAULT_LOCATION_NAME', 'Pepe Tegal, Trirenggo, Bantul (486Q+G28)'),
        'default_latitude' => env('KHGT_DEFAULT_LATITUDE') !== null && env('KHGT_DEFAULT_LATITUDE') !== ''
            ? (float) env('KHGT_DEFAULT_LATITUDE')
            : -7.8887136,
        'default_longitude' => env('KHGT_DEFAULT_LONGITUDE') !== null && env('KHGT_DEFAULT_LONGITUDE') !== ''
            ? (float) env('KHGT_DEFAULT_LONGITUDE')
            : 110.3375875,
        'connect_timeout' => (int) env('KHGT_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('KHGT_TIMEOUT', 15),
        'max_retries' => (int) env('KHGT_MAX_RETRIES', 3),
        'max_range_days' => 366,
        'preload_days' => (int) env('KHGT_PRELOAD_DAYS', 90),
        'retain_history_days' => 30,
    ],

    'prayer' => [
        'default_pre_adhan_minutes' => [
            'subuh' => 10,
            'dzuhur' => 10,
            'ashar' => 10,
            'maghrib' => 10,
            'isya' => 10,
        ],
        'default_iqamah_minutes' => [
            'subuh' => 12,
            'dzuhur' => 10,
            'ashar' => 8,
            'maghrib' => 6,
            'isya' => 0,
        ],
        'default_dim_minutes' => [
            'subuh' => 12,
            'dzuhur' => 12,
            'ashar' => 12,
            'maghrib' => 12,
            'isya' => 12,
            'jumuah' => 15,
        ],
        'default_adhan_fallback_minutes' => 4,
        'default_imsak_offset_minutes' => 10,
        'default_dhuha_offset_minutes' => 20,
        'limits' => [
            'pre_adhan' => ['min' => 0, 'max' => 30],
            'adhan_fallback' => ['min' => 2, 'max' => 8],
            'iqamah' => ['min' => 0, 'max' => 45],
            'dim' => ['min' => 5, 'max' => 45],
            'jumuah_dim' => ['min' => 5, 'max' => 60],
        ],
    ],

    'display' => [
        'debug_slides' => (bool) env('MASJID_TV_DEBUG_SLIDES', false),
        'default_slide_duration_seconds' => 25,
        'min_slide_duration_seconds' => 15,
        'max_slide_duration_seconds' => 90,
        'default_ticker_speed_px_per_sec' => 55,
        'min_ticker_speed_px_per_sec' => 18,
        'max_ticker_speed_px_per_sec' => 160,
        'default_ticker_static_interval_seconds' => 12,
        'default_ticker_pause_seconds' => 2,
        'max_ticker_message_length' => 180,
        'heartbeat_interval_seconds' => 60,
        'offline_threshold_seconds' => 150,
        'clock_drift_warning_seconds' => 5,
        'polling_interval_seconds' => 30,
        'pairing_code_ttl_minutes' => 5,
        'critical_override_default_minutes' => 10,
        'critical_override_max_minutes' => 60,
    ],

    'media' => [
        'disk' => env('MASJID_MEDIA_DISK', 'local'),
        'max_image_bytes' => 10 * 1024 * 1024,
        'max_video_bytes' => 100 * 1024 * 1024,
        'max_video_duration_seconds' => 60,
        'allowed_image_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_logo_mimes' => ['image/png', 'image/webp', 'image/svg+xml'],
        'allowed_video_mimes' => ['video/mp4'],
        'tv_width' => 1920,
        'tv_height' => 1080,
        'signed_url_ttl_minutes' => 120,
    ],

    'weather' => [
        'enabled' => (bool) env('MASJID_WEATHER_ENABLED', true),
        'provider' => (string) env('MASJID_WEATHER_PROVIDER', 'auto'),
        'bmkg_base_url' => (string) env('BMKG_API_BASE_URL', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'),
        'open_meteo_base_url' => (string) env('OPEN_METEO_API_BASE_URL', 'https://api.open-meteo.com/v1/forecast'),
        'default_bmkg_adm4' => env('BMKG_DEFAULT_ADM4', ''),
        'cache_ttl_seconds' => (int) env('MASJID_WEATHER_CACHE_SECONDS', 300),
        'stale_ttl_seconds' => (int) env('MASJID_WEATHER_STALE_SECONDS', 21600),
        'failure_cooldown_seconds' => (int) env('MASJID_WEATHER_FAILURE_COOLDOWN_SECONDS', 60),
        'connect_timeout' => (int) env('MASJID_WEATHER_CONNECT_TIMEOUT', 2),
        'timeout' => (int) env('MASJID_WEATHER_TIMEOUT', 3),
    ],

    'security' => [
        'min_password_length' => 12,
        'idle_timeout_minutes' => (int) env('MASJID_SESSION_IDLE_MINUTES', 0),
        'absolute_session_hours' => (int) env('MASJID_SESSION_ABSOLUTE_HOURS', 0),
        'tv_cookie_name' => 'mdis_tv_device_token',
    ],

    'pagination' => [
        'default_per_page' => 25,
        'allowed_per_page' => [15, 25, 50, 100],
    ],
];
