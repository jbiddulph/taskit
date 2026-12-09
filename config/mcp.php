<?php

return [
    'client_id' => env('MCP_OAUTH_CLIENT_ID'),
    'chatgpt_client_id' => env('MCP_OAUTH_CHATGPT_CLIENT_ID'),
    'offer_write_scopes' => (bool) env('MCP_OAUTH_OFFER_WRITE_SCOPES', false),
    'photo_uploads_enabled' => (bool) env('MCP_PHOTO_UPLOADS_ENABLED', false),
    'company_id' => (int) env('MCP_OAUTH_COMPANY_ID', 0),
];
