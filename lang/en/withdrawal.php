<?php

return [
    'sent_to' => 'We will send a confirmation with the date and time to :email.',
    'already_received' => 'We have already received your withdrawal (:at), but it is not finished yet. If you cannot confirm it once more, write to :email.',
    'received_not_finished' => 'We have received your withdrawal and are emailing you a confirmation. The payment system is not responding right now, so the withdrawal is not finished yet. Try again today or write to :email.',
    'mail' => [
        'subject' => 'We have received your statement of withdrawal from the ftdsk+ contract',
        'lead' => 'We have received your statement of withdrawal from the contract:',
        'statement' => 'Statement: I am exercising my 14-day right of withdrawal and withdraw from the ftdsk+ subscription contract (section 12 of the terms of service).',
        'account' => 'Account: :account',
        'subscription' => 'Subscription number: :id',
        'submitted' => 'Submitted: :at',
        'note' => 'This email confirms that we have received your statement: please keep it. If you have already been charged, section 12 of the terms of service explains how the money is refunded. Questions: :email',
    ],
];
