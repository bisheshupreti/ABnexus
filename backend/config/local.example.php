<?php
// Copy to local.php only if you need to change defaults before first setup.
// If local.php already exists, edit it instead; preserve its generated keys.
return [
    'db_host'=>'127.0.0.1',
    'db_port'=>3306,
    'db_name'=>'abnexus',
    'db_user'=>'root',
    'db_password'=>'',
    'base_url'=>'', // Automatically detects /ABnexus. Normally leave empty.
    'runner_url'=>'http://127.0.0.1:5050',
    // tools/setup.php adds secret and runner_token automatically.
];
