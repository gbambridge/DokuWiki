<?php

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;
use dokuwiki\Logger;
use dokuwiki\plugin\o365mail\SignIn;
use dokuwiki\plugin\o365mail\SmtpSender;

/**
 * Sends the wiki's mail through Office 365 and completes the sign-in
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class action_plugin_o365mail extends ActionPlugin
{
    protected const EOL = "\r\n";
    protected const SIGNIN_MINUTES = 15;

    /** @inheritdoc */
    public function register(EventHandler $controller)
    {
        // run ahead of other mail plugins, so a message is never sent twice
        $controller->register_hook('MAIL_MESSAGE_SEND', 'BEFORE', $this, 'handleSend', null, -100);
        $controller->register_hook('DOKUWIKI_STARTED', 'BEFORE', $this, 'handleReturn');
        $controller->register_hook('INDEXER_TASKS_RUN', 'BEFORE', $this, 'handleKeepAlive');
    }

    protected function helper(): helper_plugin_o365mail
    {
        return $this->loadHelper('o365mail');
    }

    // region sending

    /**
     * Deliver a message
     *
     * Until the Entra details are filled in the plugin stays out of the way. After that it takes over
     * completely: a failure is reported, never silently sent by another route.
     */
    public function handleSend(Event $event, $param)
    {
        $helper = $this->helper();
        if (!$helper->isConfigured()) return;

        $event->preventDefault();
        $event->stopPropagation();

        try {
            $signIn = $helper->signIn();
            $token = $signIn->accessToken();
            $account = $signIn->account();
            $mailbox = $helper->setting('sender') ?: $account;
            [$recipients, $mime] = $this->buildMessage($event->data, $mailbox);

            $sender = new SmtpSender(
                $helper->setting('smtphost'),
                (int)$helper->setting('smtpport'),
                parse_url(DOKU_URL, PHP_URL_HOST) ?: 'localhost'
            );
            $refused = $sender->send($account, $mailbox, $token, $recipients, $mime);
            if ($refused) $this->report('some recipients were refused: ' . implode(', ', $refused));
            $ok = true;
        } catch (RuntimeException $e) {
            $this->report($e->getMessage());
            $ok = false;
        }

        $event->result = $ok;
        $event->data['success'] = $ok;
    }

    /**
     * @return array{0: string[], 1: string} bare recipient addresses, complete message
     */
    protected function buildMessage(array $data, string $mailbox): array
    {
        global $conf;
        /** @var Mailer $mailer */
        $mailer = $data['mail'];

        $recipients = [];
        foreach (['to', 'cc', 'bcc'] as $field) {
            if (!$data[$field]) continue;
            foreach (explode(', ', (string)$mailer->cleanAddress($data[$field])) as $address) {
                $address = $this->bareAddress($address);
                if ($address !== '') $recipients[strtolower($address)] = $address;
            }
        }
        if (!$recipients) throw new RuntimeException('the message has no valid recipient');

        // Office 365 only accepts the mailbox's own address in From. Keep the display name, and send
        // replies to whoever DokuWiki meant the message to come from.
        $from = (string)$mailer->cleanAddress($data['from'] ?: $conf['mailfrom']);
        $name = trim((string)strstr($from, '<', true));
        $original = $this->bareAddress($from);

        $mailer->setHeader('Bcc', ''); // Bcc recipients must not appear in the message
        $mailer->setHeader('Return-Path', '');
        $mailer->from("$name <$mailbox>");

        $mime = $mailer->dump(); // call only once: a second call would repeat the subject prefix
        if ($mime === false) throw new RuntimeException('the message is empty');
        $mime = preg_replace('/\r\n|\r|\n/', self::EOL, $mime);

        [$headers] = explode(self::EOL . self::EOL, $mime, 2);
        if ($original !== '' && strcasecmp($original, $mailbox) && !preg_match('/^Reply-To:/mi', $headers)) {
            $mime = "Reply-To: $from" . self::EOL . $mime;
        }
        return [array_values($recipients), $mime];
    }

    protected function bareAddress(string $address): string
    {
        return trim(preg_match('/<([^>]*)>/', $address, $m) ? $m[1] : $address);
    }

    protected function report(string $problem): void
    {
        $text = sprintf($this->getLang('error'), $problem);
        Logger::error($text);
        msg(hsc($text), -1, '', '', MSG_MANAGERS_ONLY);
    }

    // endregion
    // region sign-in

    /**
     * Microsoft sends the browser back to doku.php with a one-time code
     */
    public function handleReturn(Event $event, $param)
    {
        global $INPUT;

        $state = $INPUT->get->str('state');
        if (!str_starts_with($state, 'o365mail.')) {
            $this->warnAdmin();
            return;
        }
        if (!auth_isadmin()) return;

        $pending = $_SESSION[DOKU_COOKIE]['o365mail'] ?? [];
        unset($_SESSION[DOKU_COOKIE]['o365mail']); // each attempt works once

        $helper = $this->helper();
        try {
            if (
                !hash_equals($pending['state'] ?? '', $state) ||
                ($pending['time'] ?? 0) < time() - self::SIGNIN_MINUTES * 60
            ) {
                throw new RuntimeException($this->getLang('stale'));
            }
            if ($INPUT->get->has('error')) {
                throw new RuntimeException(
                    SignIn::explain($INPUT->get->str('error_description') ?: $INPUT->get->str('error'))
                );
            }
            $account = $helper->signIn()->finish(
                $INPUT->get->str('code'),
                $helper->redirectUri(),
                $pending['verifier']
            );
            msg(hsc(sprintf($this->getLang('connectok'), $account)), 1);
        } catch (RuntimeException $e) {
            msg(hsc(sprintf($this->getLang('connectfail'), $e->getMessage())), -1);
        }
        send_redirect($helper->adminUrl());
    }

    /**
     * Mail failures are easy to miss, so tell admins on every page
     */
    protected function warnAdmin(): void
    {
        global $INPUT;
        if (!auth_isadmin() || $INPUT->str('page') === 'o365mail') return;
        $helper = $this->helper();
        if (!$helper->isConfigured() || $helper->signIn()->problem() === '') return;
        $link = '<a href="' . hsc($helper->adminUrl()) . '">' . hsc($this->getLang('reconnect')) . '</a>';
        msg(sprintf(hsc($this->getLang('banner')), $link), -1, '', '', MSG_ADMINS_ONLY);
    }

    /** Runs quietly in the background when somebody views a page; other background jobs carry on as normal */
    public function handleKeepAlive(Event $event, $param)
    {
        $helper = $this->helper();
        if (!$helper->isConfigured()) return;
        try {
            $helper->signIn()->keepAlive();
        } catch (RuntimeException $e) {
            Logger::error(sprintf($this->getLang('error'), $e->getMessage()));
        }
    }

    // endregion
}
