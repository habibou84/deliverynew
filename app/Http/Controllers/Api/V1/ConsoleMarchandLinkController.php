<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Platform\MarchandLink;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Console › Réglages › Liaison avec Jibiat Marchand : les deux secrets partagés et les adresses de Jibiat Marchand,
 * réglés par le Propriétaire sans toucher au fichier .env du serveur. Un secret n'est jamais renvoyé : seulement son
 * empreinte, à comparer avec celle de la console de Jibiat Marchand.
 */
class ConsoleMarchandLinkController extends Controller
{
    public function __construct(private readonly MarchandLink $link) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->link->state()]);
    }

    public function update(Request $request): JsonResponse
    {
        $secret = ['nullable', 'string', 'min:'.MarchandLink::SECRET_MIN, 'max:200', 'regex:/^[\x21-\x7E]+$/'];
        $origin = ['nullable', 'string', 'max:200', 'regex:/^https:\/\/([a-z0-9-]+\.)+[a-z]{2,}(:\d{2,5})?\/?$/i'];
        $data = $request->validate([
            'premium_secret' => $secret,
            'connect_secret' => $secret,
            'url' => $origin,
            'api_url' => $origin,
            'redirect_hosts' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
                foreach (MarchandLink::hosts((string) $value) as $host) {
                    if (preg_match('/^(\*\.)?([a-z0-9-]+\.)+[a-z]{2,}$/', $host) !== 1) {
                        $fail("« {$host} » n'est pas un nom de domaine (exemple : jibiat-marchand.com ou *.jibiat-marchand.com).");
                    }
                }
            }],
        ], [
            'premium_secret.regex' => 'Le secret ne contient ni espace ni accent.',
            'connect_secret.regex' => 'Le secret ne contient ni espace ni accent.',
            'url.regex' => 'Adresse attendue : https://, un nom de domaine, sans chemin (exemple : https://jibiat-marchand.com).',
            'api_url.regex' => 'Adresse attendue : https://, un nom de domaine, sans chemin (exemple : https://api.jibiat-marchand.com).',
        ], [
            'premium_secret' => 'secret des cartes Premium', 'connect_secret' => 'secret de la connexion directe',
            'url' => 'site de Jibiat Marchand', 'api_url' => 'API de Jibiat Marchand', 'redirect_hosts' => 'domaines de retour',
        ]);

        $this->link->save($data);

        return response()->json(['data' => $this->link->state(), 'message' => 'Liaison enregistrée.']);
    }

    /** Retire la valeur de la console : celle du fichier .env du serveur sert de nouveau */
    public function reset(string $field): JsonResponse
    {
        $this->link->reset($field);

        return response()->json(['data' => $this->link->state()]);
    }
}
