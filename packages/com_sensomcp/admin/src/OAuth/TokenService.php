<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\OAuth;

use Joomla\CMS\Factory;

\defined('_JEXEC') or die;

/**
 * Émission et validation des jetons.
 *
 * Access token = JWT compact signé HS256 avec une clé DÉRIVÉE du secret du site
 * (HMAC avec un libellé propre au composant, `kid` = KEY_ID) — auto-porté (aucune table).
 * Depuis 1.8.1 : le secret brut n'est plus utilisé comme clé (séparation des usages : une
 * signature calculée ailleurs avec le secret brut ne peut pas servir de signature de jeton).
 * Les jetons signés avant 1.8.1 sont refusés : le client en obtient un nouveau par son refresh
 * token (chaîne opaque en base, indépendante du secret), sans reconnexion. Le claim `aud` porte l'URI canonique du serveur MCP : le
 * serveur de ressource DOIT valider cette audience (spec MCP / RFC 8707).
 *
 * Codes d'autorisation et refresh tokens = chaînes opaques aléatoires,
 * stockées hachées (SHA-256) côté serveur.
 */
final class TokenService
{
    /** Durée de vie de l'access token (secondes). */
    public const ACCESS_TTL = 3600;

    /** Identifiant de la clé de signature (en-tête `kid`) ; à changer si la dérivation change. */
    public const KEY_ID = 'smcp-at-v1';

    /** Clé HMAC des jetons d'accès, dérivée du secret du site. */
    private function signingKey(): string
    {
        $secret = (string) Factory::getApplication()->get('secret', '');

        if ($secret === '') {
            throw new OAuthException('server_error', 'Secret du site absent', 500);
        }

        return hash_hmac('sha256', 'sensomcp/oauth/access-token/' . self::KEY_ID, $secret, true);
    }

    /**
     * Émet un access token signé.
     *
     * @return array{0:string,1:int}  [token, expires_in]
     */
    public function issueAccessToken(int $userId, string $clientId, string $scope, string $audience): array
    {
        $now = time();

        $payload = [
            // Même valeur que l'issuer annoncé (non vérifié à la lecture : seule
            // l'audience l'est, l'option de repli ne casse donc pas les jetons émis).
            'iss'       => Metadata::issuer(),
            'sub'       => (string) $userId,
            'aud'       => $audience,
            'client_id' => $clientId,
            'scope'     => $scope,
            'iat'       => $now,
            'nbf'       => $now,
            'exp'       => $now + self::ACCESS_TTL,
            'jti'       => bin2hex(random_bytes(8)),
        ];

        $header  = ['alg' => 'HS256', 'typ' => 'at+jwt', 'kid' => self::KEY_ID];
        $segments = [
            Pkce::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
            Pkce::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
        ];
        $signing   = implode('.', $segments);
        $signature = Pkce::base64UrlEncode(hash_hmac('sha256', $signing, $this->signingKey(), true));

        return [$signing . '.' . $signature, self::ACCESS_TTL];
    }

    /**
     * Valide un access token et renvoie ses claims.
     *
     * @throws OAuthException  si signature/expiration/audience invalides.
     */
    public function verifyAccessToken(string $token, string $expectedAudience): array
    {
        $parts = explode('.', $token);

        if (\count($parts) !== 3) {
            throw new OAuthException('invalid_token', 'Format de jeton invalide', 401);
        }

        [$h, $p, $sig] = $parts;

        $header = json_decode(self::base64UrlDecode($h), true);

        if (!\is_array($header) || ($header['alg'] ?? '') !== 'HS256' || ($header['kid'] ?? '') !== self::KEY_ID) {
            throw new OAuthException('invalid_token', 'Clé de signature inconnue', 401);
        }

        $expected = Pkce::base64UrlEncode(hash_hmac('sha256', $h . '.' . $p, $this->signingKey(), true));

        if (!hash_equals($expected, $sig)) {
            throw new OAuthException('invalid_token', 'Signature invalide', 401);
        }

        $payload = json_decode(self::base64UrlDecode($p), true);

        if (!\is_array($payload)) {
            throw new OAuthException('invalid_token', 'Charge utile illisible', 401);
        }

        $now = time();

        if (($payload['exp'] ?? 0) < $now) {
            throw new OAuthException('invalid_token', 'Jeton expiré', 401);
        }

        if (($payload['nbf'] ?? 0) > $now + 60) {
            throw new OAuthException('invalid_token', 'Jeton pas encore valide', 401);
        }

        if (($payload['aud'] ?? '') !== $expectedAudience) {
            throw new OAuthException('invalid_token', 'Audience invalide', 401);
        }

        return $payload;
    }

    /** Chaîne opaque aléatoire (base64url), pour codes et refresh tokens. */
    public function opaque(int $bytes = 32): string
    {
        return Pkce::base64UrlEncode(random_bytes($bytes));
    }

    /** Hachage de stockage d'une chaîne opaque. */
    public function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    private static function base64UrlDecode(string $data): string
    {
        $pad = \strlen($data) % 4;

        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }

        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}
