<?php
// Configure these values in your hosting provider's environment settings.
define('SITE_NAME', getenv('SITE_NAME') ?: 'Aliyan Online Service Portal');
define('SETUP_KEY', getenv('SETUP_KEY') ?: ''); // Required once to create the first admin account.
define('KENDRA_ID', getenv('KENDRA_ID') ?: '');
define('CONTACT', getenv('CONTACT') ?: '');
define('DATA_DIR', getenv('DATA_DIR') ?: (__DIR__ . '/data'));
define('MAX_FILE_MB', 5);
