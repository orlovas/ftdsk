<?php

return [
    'sent_to' => 'We will send a confirmation with the date and time to :email.',
    'received_not_finished' => 'We have received your withdrawal and emailed you a confirmation. The payment system is not responding right now, so it is not finished yet: try again later or write to :email.',
    'mail' => [
        'subject' => 'We have received your withdrawal from the ftdsk+ contract',
        'lead' => 'We have received your statement of withdrawal from the contract.',
        'statement' => 'Statement: I withdraw from the ftdsk+ subscription contract within 14 days (section 12 of the terms of service).',
        'account' => 'Account: :account',
        'subscription' => 'Subscription number: :id',
        'submitted' => 'Submitted: :at',
        'note' => 'This email confirms that we have received your statement: please keep it. If you have already been charged, section 12 of the terms of service explains how the money is refunded. Questions: :email',
    ],
];
