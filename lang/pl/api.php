<?php

// REST API error messages (stable codes). SK and PL are drafts for native review.
return [
    'error' => [
        'unauthenticated' => 'Zaloguj się prawidłowym tokenem API.',
        'api_disabled' => 'Dostęp przez API jest wyłączony.',
        'api_sensitive_disabled' => 'Dostęp przez API do finansów i zdrowia jest wyłączony.',
        'insufficient_scope' => 'Ten token nie ma wymaganego dostępu.',
        'forbidden' => 'Nie masz do tego uprawnień.',
        'not_found' => 'Nie znaleziono.',
        'validation_failed' => 'Przesłane dane są nieprawidłowe.',
        'conflict' => 'To jest sprzeczne z aktualnym stanem.',
        'idempotency_conflict' => 'Ten klucz idempotentności został już użyty dla innego żądania.',
        'idempotency_in_progress' => 'To samo żądanie jest jeszcze przetwarzane. Spróbuj ponownie za chwilę.',
        'locked' => 'To jest teraz zablokowane.',
        'too_many_requests' => 'Zbyt wiele żądań. Spróbuj później.',
        'server_error' => 'Coś poszło nie tak. Nic nie zostało zmienione.',
    ],
];
