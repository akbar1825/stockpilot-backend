<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'debug' => Env::get('APP_DEBUG', 'false') === 'true',
    'jwt_ttl' => (int) Env::get('JWT_TTL_MINUTES', '480') * 60,
    'cors_origins' => array_values(array_filter(array_map('trim', explode(',', Env::get('CORS_ORIGINS', 'http://localhost:5173,http://localhost:3000'))))),
];
