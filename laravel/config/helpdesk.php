<?php

return [

    // URL del frontend (enlaces enviados por correo).
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Verificación de correo por OTP (registro).
    'otp' => [
        'digitos' => 6,
        'vigencia_minutos' => 10,
        'max_intentos' => 5,
        'espera_reenvio_segundos' => 60,
    ],

    // Inicio de sesión: intentos fallidos permitidos por correo e IP antes del bloqueo temporal.
    'login' => [
        'max_intentos' => 5,
        'bloqueo_segundos' => 60,
    ],

    // Plazo técnico por nivel de atención, en horas. Se pausa en estados con pausa_tiempo.
    'sla_horas' => [1 => 24, 2 => 48],

    // Adjuntos opcionales de tickets y mensajes (disco privado 'local').
    'adjuntos' => [
        'max_archivos' => 5,
        'max_kb' => 5120,
        'extensiones' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'],
    ],

    // Inteligencia artificial (API de OpenAI). Sin OPENAI_API_KEY el sistema usa la
    // clasificación predeterminada y el chatbot responde solo con la base de conocimiento.
    'ia' => [
        'api_key' => env('OPENAI_API_KEY'),
        'modelo' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
        // Esfuerzo de razonamiento (low, medium, high). Vacío: no se envía (modelos sin razonamiento).
        'esfuerzo' => env('OPENAI_REASONING_EFFORT'),
        'url' => rtrim(env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 15),
    ],

    // Recepción automática de respuestas de docentes (Gmail API, OAuth 2.0, solo lectura).
    // Sin las tres credenciales queda desactivada y la respuesta se registra a mano.
    'gmail' => [
        'client_id' => env('GMAIL_CLIENT_ID'),
        'client_secret' => env('GMAIL_CLIENT_SECRET'),
        'refresh_token' => env('GMAIL_REFRESH_TOKEN'),
        // Cliente OAuth de escritorio: Google redirige a esta dirección local con el código.
        'redirect_uri' => env('GMAIL_REDIRECT_URI', 'http://127.0.0.1:8765'),
        // Buzón que lee el sistema: la cuenta de MAIL_* que envía las solicitudes.
        'buzon' => env('GMAIL_BUZON', env('MAIL_FROM_ADDRESS')),
        'timeout' => (int) env('GMAIL_TIMEOUT', 15),
        // Token del punto POST /api/sistema/revisar-respuestas-docentes (servidores sin cron).
        // Vacío: el punto responde 404.
        'token_revision' => env('GMAIL_TOKEN_REVISION'),
        // Mensajes revisados por derivación abierta en cada ejecución.
        'max_mensajes' => 10,
        // Longitud máxima de la respuesta registrada (el resto se recorta).
        'max_caracteres' => 5000,
    ],

    // Cuenta inicial del Director (DirectorInicialSeeder). Definir solo en .env.
    'director' => [
        'name' => env('DIRECTOR_NAME', 'Director DEDTE'),
        'email' => env('DIRECTOR_EMAIL'),
        'password' => env('DIRECTOR_PASSWORD'),
    ],

];
