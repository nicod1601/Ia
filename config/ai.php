<?php

return [
    // Toute API compatible avec le format "OpenAI chat completions" fonctionne
    // (Ollama sur ta machine par défaut). Voir le README.
    'base_url' => env('AI_BASE_URL', 'http://localhost:11434/v1'),
    'api_key' => env('AI_API_KEY'),
    'model' => env('AI_MODEL', 'gemma3:4b'),

    'system_prompt' => env('AI_SYSTEM_PROMPT', 'Tu es un assistant utile et bienveillant. Réponds dans la langue de la personne, clairement et sans détour. Utilise le Markdown quand cela aide la lecture. Si tu ne sais pas, dis-le.'),
];
