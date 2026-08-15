<?php

return [
    'accounts' => [
        'lock_after_days' => 'Buchungen automatisch sperren nach Tagen',
        'lock_after_days_help' => 'Leer lassen, um die automatische Sperre zu deaktivieren. Die Frist beginnt beim Anlegen der Buchung.',
    ],
    'locks' => [
        'status' => 'Sperrstatus',
        'locked' => 'Gesperrt',
        'unlocked' => 'Entsperrt',
        'automatic' => 'Automatisch gesperrt',
        'admin' => 'Administrativ gesperrt',
        'override' => 'Manuell entsperrt; die automatische Sperre ist für diese Buchung deaktiviert.',
        'lock_heading' => 'Buchungssperre',
        'lock_help' => 'Die Sperre verhindert Korrektur und Löschung durch normale Schreibberechtigte. Die administrative Direktbearbeitung bleibt möglich.',
        'unlock_help' => 'Das Entsperren nimmt diese Buchung dauerhaft von der Automatik aus, bis ein Administrator sie erneut sperrt.',
        'lock_action' => 'Buchung sperren',
        'unlock_action' => 'Buchung entsperren',
        'lock_confirm' => 'Diese Buchung sperren?',
        'unlock_confirm' => 'Diese Buchung entsperren und ihre automatische Sperre dauerhaft deaktivieren?',
        'locked_notice' => 'Die Buchung wurde gesperrt.',
        'unlocked_notice' => 'Die Buchung wurde entsperrt.',
        'reason' => 'Administrativer Grund',
        'blocked' => 'Diese Buchung ist gesperrt und kann nicht korrigiert oder gelöscht werden.',
    ],
    'recent' => [
        'title' => 'Letzte Buchungen',
        'intro' => 'Neueste Buchungen, Korrekturen und Löschungen aus deinen lesbaren Konten.',
        'none' => 'Es gibt noch keine Buchungsaktivität.',
        'created' => 'Neue Buchung',
        'automatic' => 'Automatische Buchung',
        'correction' => 'Korrektur',
        'deletion' => 'Löschung',
        'actor' => 'Von :actor',
    ],
];
