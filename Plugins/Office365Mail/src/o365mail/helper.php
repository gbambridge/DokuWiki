<?php

use dokuwiki\Extension\Plugin;
use dokuwiki\plugin\o365mail\SignIn;
use dokuwiki\plugin\o365mail\TokenStore;

/**
 * Settings shared by the mail and admin parts
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class helper_plugin_o365mail extends Plugin
{
    /** Have the Microsoft Entra details been filled in? */
    public function isConfigured(): bool
    {
        return $this->setting('tenant') !== ''
            && $this->setting('clientid') !== ''
            && $this->setting('secret') !== '';
    }

    public function setting(string $key): string
    {
        return trim((string)$this->getConf($key));
    }

    public function signIn(): SignIn
    {
        global $conf;
        return new SignIn(
            new TokenStore($conf['metadir'] . '/_o365mail.php'),
            $this->setting('loginbase'),
            $this->setting('tenant'),
            $this->setting('clientid'),
            $this->setting('secret')
        );
    }

    /** Where Microsoft sends the browser after signing in */
    public function redirectUri(): string
    {
        return DOKU_URL . 'doku.php';
    }

    public function adminUrl(): string
    {
        return DOKU_URL . 'doku.php?do=admin&page=o365mail';
    }
}
