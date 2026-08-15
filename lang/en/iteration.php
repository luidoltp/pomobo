<?php

return [
    'accounts' => [
        'lock_after_days' => 'Automatically lock transactions after this many days',
        'lock_after_days_help' => 'Leave empty to disable automatic locking. The period starts when the transaction is created.',
    ],
    'locks' => [
        'status' => 'Lock status',
        'locked' => 'Locked',
        'unlocked' => 'Unlocked',
        'automatic' => 'Automatically locked',
        'admin' => 'Locked by an administrator',
        'override' => 'Manually unlocked; automatic locking is disabled for this transaction.',
        'lock_heading' => 'Transaction lock',
        'lock_help' => 'Locking prevents normal writers from correcting or deleting this transaction. Administrative direct editing remains available.',
        'unlock_help' => 'Unlocking permanently exempts this transaction from automatic locking until an administrator locks it again.',
        'lock_action' => 'Lock transaction',
        'unlock_action' => 'Unlock transaction',
        'lock_confirm' => 'Lock this transaction?',
        'unlock_confirm' => 'Unlock this transaction and disable automatic locking for it?',
        'locked_notice' => 'The transaction was locked.',
        'unlocked_notice' => 'The transaction was unlocked.',
        'reason' => 'Administrative reason',
        'blocked' => 'This transaction is locked and cannot be corrected or deleted.',
    ],
    'recent' => [
        'title' => 'Recent transactions',
        'intro' => 'Latest transactions, corrections, and deletions across your readable accounts.',
        'none' => 'No transaction activity is available.',
        'created' => 'New transaction',
        'automatic' => 'Automatic transaction',
        'correction' => 'Correction',
        'deletion' => 'Deletion',
        'actor' => 'By :actor',
    ],
];
