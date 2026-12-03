<?php

// the env default of the Google web client id; the panel's google_client_id setting wins (Common::whiteLabel)
return [
    'google_client_id' => env('GOOGLE_CLIENT_ID', ''),
];
