<?php

namespace dokuwiki\plugin\o365mail;

use dokuwiki\HTTP\DokuHTTPClient;

/**
 * Signs a person in at Microsoft and keeps the resulting access up to date
 *
 * OAuth 2.0 authorisation code flow with PKCE. Knows nothing about how mail is sent.
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class SignIn
{
    /** Permission to send mail, nothing else; the rest identifies the account and allows renewal */
    protected const SCOPE = 'openid profile offline_access https://outlook.office.com/SMTP.Send';

    protected const RENEW_AFTER = 7 * 86400; // Microsoft drops a sign-in unused for 90 days
    protected const RETRY_AFTER = 86400;

    protected const HINTS = [
        'AADSTS7000222' => 'The client secret has expired. Create a new one in Entra and paste it into the settings.',
        'AADSTS7000215' => 'The client secret is wrong. Use the secret\'s Value, not its Secret ID.',
        'AADSTS700016' => 'The application (client) ID was not found in this tenant.',
        'AADSTS90002' => 'The tenant ID was not found.',
        'AADSTS65004' => 'The permission request was declined.',
        'AADSTS65001' => 'The app has not been approved. An Office 365 admin may need to approve it.',
        'AADSTS90094' => 'An Office 365 admin needs to approve this app.',
        'AADSTS50105' => 'This account has not been given access to the app in Entra.',
        'AADSTS53003' => 'A Conditional Access policy blocked the sign-in.',
        'AADSTS700082' => 'The sign-in lapsed because it was unused for too long. Please reconnect.',
        'AADSTS50173' => 'The sign-in was cancelled, for example by a password reset. Please reconnect.',
        'AADSTS50076' => 'Microsoft wants multi-factor sign-in again. Please reconnect.',
        'AADSTS50057' => 'The connected account has been disabled.',
    ];

    public function __construct(
        protected TokenStore $store,
        protected string $loginBase,
        protected string $tenant,
        protected string $clientId,
        protected string $secret
    ) {
    }

    // region connecting

    /**
     * Address of Microsoft's sign-in page
     *
     * @param string $verifier random PKCE value, to be presented again in finish()
     */
    public function startUrl(string $redirectUri, string $state, string $verifier): string
    {
        return $this->endpoint('authorize') . '?' . http_build_query([
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => $redirectUri,
            'scope' => self::SCOPE,
            'state' => $state,
            'prompt' => 'select_account',
            'code_challenge' => self::base64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ], '', '&');
    }

    /**
     * Swap the one-time code from Microsoft for a lasting sign-in
     *
     * @return string the account that was connected
     */
    public function finish(string $code, string $redirectUri, string $verifier): string
    {
        $reply = $this->request([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);
        if (empty($reply['refresh_token'])) {
            throw new \RuntimeException('Microsoft did not grant lasting access');
        }
        if (isset($reply['scope']) && stripos($reply['scope'], 'SMTP.Send') === false) {
            throw new \RuntimeException('Microsoft did not grant permission to send mail');
        }
        $account = self::accountFrom($reply['id_token'] ?? '');
        if ($account === '') {
            throw new \RuntimeException('Microsoft did not say which account signed in');
        }
        $this->store->save(self::record($reply, ['account' => $account]));
        return $account;
    }

    public function disconnect(): void
    {
        $this->store->clear();
    }

    // endregion
    // region using the connection

    public function account(): string
    {
        return $this->store->load()['account'] ?? '';
    }

    /** What went wrong at the last renewal, empty if all is well */
    public function problem(): string
    {
        return $this->store->load()['error'] ?? '';
    }

    /**
     * A currently valid access token, renewed first if necessary
     */
    public function accessToken(): string
    {
        $data = $this->store->load();
        if (empty($data['refresh'])) {
            throw new \RuntimeException('not connected. An admin needs to connect it on the Office 365 mail page');
        }
        if (($data['expires'] ?? 0) > time() + 120) return $data['access'];
        return $this->renew($data);
    }

    /**
     * Renew now and then even if no mail is sent, so a quiet wiki doesn't lose its sign-in
     */
    public function keepAlive(): void
    {
        $data = $this->store->load();
        if (empty($data['refresh'])) return;
        if (time() - ($data['renewed'] ?? 0) < self::RENEW_AFTER) return;
        if (time() - ($data['tried'] ?? 0) < self::RETRY_AFTER) return;
        $data['tried'] = time();
        $this->store->save($data);
        $this->renew($data);
    }

    protected function renew(array $data): string
    {
        try {
            $reply = $this->request([
                'grant_type' => 'refresh_token',
                'refresh_token' => $data['refresh'],
                'scope' => self::SCOPE,
            ]);
        } catch (RefusedException $e) {
            // Microsoft said no, as opposed to being unreachable: tell the admin
            $data['error'] = $e->getMessage();
            $this->store->save($data);
            throw $e;
        }
        unset($data['error'], $data['tried']);
        $data = self::record($reply, $data);
        $this->store->save($data);
        return $data['access'];
    }

    // endregion
    // region internals

    protected static function record(array $reply, array $data): array
    {
        $data['access'] = $reply['access_token'];
        $data['expires'] = time() + (int)($reply['expires_in'] ?? 0);
        $data['refresh'] = $reply['refresh_token'] ?? $data['refresh'];
        $data['renewed'] = time();
        return $data;
    }

    /**
     * The ID token came straight from Microsoft over HTTPS, so it can be read without checking its signature
     */
    protected static function accountFrom(string $idToken): string
    {
        $payload = explode('.', $idToken)[1] ?? '';
        $claims = json_decode((string)base64_decode(strtr($payload, '-_', '+/')), true);
        return (string)($claims['preferred_username'] ?? '');
    }

    protected function endpoint(string $name): string
    {
        return rtrim($this->loginBase, '/') . '/' . rawurlencode($this->tenant) . '/oauth2/v2.0/' . $name;
    }

    protected function request(array $fields): array
    {
        $http = new DokuHTTPClient();
        $http->debug = false; // DokuWiki's ?httpdebug would otherwise print the secret
        $http->max_redirect = 0; // never forward credentials to another address
        $http->keep_alive = false;
        $http->timeout = 20;
        $http->headers['Content-Type'] = 'application/x-www-form-urlencoded';

        $fields += ['client_id' => $this->clientId, 'client_secret' => $this->secret];
        $http->sendRequest($this->endpoint('token'), http_build_query($fields, '', '&'), 'POST');

        $status = (int)$http->status;
        $reply = json_decode((string)$http->resp_body, true);
        if ($status === 200 && !empty($reply['access_token'])) return $reply;
        if ($status >= 400 && $status < 500 && isset($reply['error']) && $status !== 429) {
            throw new RefusedException(self::explain($reply['error_description'] ?? $reply['error']));
        }
        throw new \RuntimeException("could not reach Microsoft's sign-in service (status $status) " . $http->error);
    }

    /**
     * Turn Microsoft's error text into something readable
     */
    public static function explain(string $text): string
    {
        $text = trim((string)strtok($text, "\r\n"));
        if (preg_match('/\bAADSTS\d+\b/', $text, $m) && isset(self::HINTS[$m[0]])) {
            return self::HINTS[$m[0]] . " [$m[0]]";
        }
        return $text;
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    // endregion
}
