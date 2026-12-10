<?php

return [
    'api_key' => env('OPENAI_API_KEY'),
    'model' => env('OPENAI_CNIS_MODEL', 'gpt-6.2-astra'),
    'official_domains' => ['csg.gob.mx', 'imss.gob.mx', 'dof.gob.mx', 'gob.mx'],
];
