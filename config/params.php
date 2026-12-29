<?php

declare(strict_types=1);

return [
    'rasuvaeff/yii3-ab-testing' => [
        // name => definition, read by ConfigExperimentProvider; not used with experiments in a database
        'experiments' => [],
        // context attributes stored with the events, so that a report can be split by them
        'dimensions' => [],
        // at least 32 bytes each: the first one signs, all of them are accepted
        'signingKeys' => [],
        // seconds during which the receipt of an exposure is accepted
        'receiptMaxAge' => 2_592_000,
        // whoever has a variant keeps it when the weights change: in the bound AssignmentStore,
        // or in a signed cookie when none is bound
        'keepVariants' => true,
        // a visitor who signs in keeps the variants seen as a guest; needs a UserIdProvider
        'transferOnSignIn' => false,
        'cookies' => [
            // false only where there is no HTTPS: a browser drops a Secure cookie there
            'secure' => true,
            'sameSite' => 'Lax',
            'maxAge' => 31_536_000,
            'domain' => null,
            'path' => '/',
            'subject' => 'ab_id',
            'variants' => 'ab_variants',
        ],
    ],
];
