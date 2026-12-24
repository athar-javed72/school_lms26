<?php

declare(strict_types=1);

return [
    'template_not_found' => 'This event has no template for that channel.',
    'template_body_required' => 'The :locale message cannot be empty.',
    'template_unknown_placeholder' => 'Unknown placeholders: :placeholders. Use only the placeholders listed for this event.',
    'template_placeholder_required' => 'The {{ :placeholder }} placeholder must stay in this message; without it the message is useless to the recipient.',
    'event_not_found' => 'This notification event is not registered.',
    'rule_not_editable' => 'Audience and channels for this event are chosen each time it is sent.',
    'rule_channels_required' => 'Choose at least one channel.',
    'rule_recipients_required' => 'Choose at least one recipient group.',
    'provider_driver_invalid' => 'This provider driver is not available here.',
    'provider_url_required' => 'The credentials must include a valid HTTPS "url" for the provider API.',
    'provider_redirect_blocked' => 'Provider redirects are not allowed for security reasons.',
    'provider_credentials_json' => 'Credentials must be a JSON object, for example {"url": "https://…", "auth": {…}}.',
    'provider_test_no_mobile' => 'Add a mobile number to your profile first; test messages are only sent to your own number.',
    'provider_test_throttled' => 'Too many test messages. Wait a minute and try again.',
    'resend_not_failed' => 'Only failed messages can be resent.',
    'resend_sensitive' => 'This message contained a one-time code and cannot be resent. The recipient should request a new code.',
    'resend_no_credits' => 'The SMS credit limit for this month has been reached.',
    'broadcast_no_recipients' => 'No active staff match this audience.',
    'broadcast_credits_exceeded' => 'This broadcast needs about :segments SMS segments but only :remaining remain this month. Remove the SMS channel or narrow the audience.',
    'broadcast_channels_required' => 'Choose at least one channel.',
    'broadcast_branch_required' => 'Choose a branch; you can only broadcast to branches you manage.',
];
