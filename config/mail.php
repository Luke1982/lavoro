<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [
        'graph' => [
            'transport' => 'graph',
        ],

        /**
         * The customer's post. Which server sits behind it is per tenant in
         * general_settings, not here: one server in .env would have every
         * customer's mail leave from the first one's mailbox.
         */
        'tenant' => [
            'transport' => 'tenant',
        ],

        /**
         * Our own post: invoices to the tenants. Deliberately separate from the
         * customer's mailer, so a customer who breaks their mail server does
         * not hold up our invoices.
         */
        'landlord' => [
            'transport' => env('LANDLORD_MAIL_MAILER', 'smtp'),
            'scheme' => env('LANDLORD_MAIL_SCHEME'),
            'url' => env('LANDLORD_MAIL_URL'),
            'host' => env('LANDLORD_MAIL_HOST', '127.0.0.1'),
            'port' => env('LANDLORD_MAIL_PORT', 2525),
            'username' => env('LANDLORD_MAIL_USERNAME'),
            'password' => env('LANDLORD_MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
            'from' => [
                'address' => env('LANDLORD_MAIL_FROM_ADDRESS', 'info@majorlabel.nl'),
                'name' => env('LANDLORD_MAIL_FROM_NAME', 'MajorLabel'),
            ],

            /**
             * Where every invoice is put back in the Sent folder
             * (ImapSentCopier). Server and login are the SMTP ones unless set
             * -- also when set but left empty; port 993 means TLS, any other
             * STARTTLS; without a folder it is looked up on the server.
             */
            'imap' => [
                'copy' => (bool) env('LANDLORD_IMAP_COPY', true),
                'host' => env('LANDLORD_IMAP_HOST') ?: env('LANDLORD_MAIL_HOST'),
                'port' => (int) (env('LANDLORD_IMAP_PORT') ?: 993),
                'username' => env('LANDLORD_IMAP_USERNAME') ?: env('LANDLORD_MAIL_USERNAME'),
                'password' => env('LANDLORD_IMAP_PASSWORD') ?: env('LANDLORD_MAIL_PASSWORD'),
                'sent_folder' => env('LANDLORD_IMAP_SENT_FOLDER') ?: null,
            ],
        ],

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | How much a mail may carry in files, in megabytes. Encoding a file for
    | mail makes it a third larger, so 15 stays under the 25 most mail servers
    | accept; raise it only for a server known to take more.
    |
    */

    'max_attachments_mb' => (int) env('MAIL_MAX_ATTACHMENTS_MB', 15),

];
