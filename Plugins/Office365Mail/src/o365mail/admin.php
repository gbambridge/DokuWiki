<?php

use dokuwiki\Extension\AdminPlugin;
use dokuwiki\Form\Form;
use dokuwiki\plugin\o365mail\SignIn;

/**
 * Connect, disconnect and test
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class admin_plugin_o365mail extends AdminPlugin
{
    /** @inheritdoc */
    public function getMenuSort()
    {
        return 200;
    }

    /** @inheritdoc */
    public function handle()
    {
        global $INPUT;
        $action = $INPUT->post->str('o365mail');
        if ($action === '' || !checkSecurityToken()) return;

        if ($action === 'connect') $this->connect();
        if ($action === 'disconnect') {
            $this->helper()->signIn()->disconnect();
            msg(hsc($this->getLang('disconnected')), 1);
        }
        if ($action === 'test') $this->test(trim($INPUT->post->str('to')));
    }

    protected function helper(): helper_plugin_o365mail
    {
        return $this->loadHelper('o365mail');
    }

    /**
     * Hand the browser over to Microsoft's sign-in page
     */
    protected function connect(): void
    {
        $helper = $this->helper();
        if (!$helper->isConfigured()) return;

        $state = 'o365mail.' . bin2hex(random_bytes(16));
        $verifier = SignIn::base64url(random_bytes(48));

        @session_start(); // DokuWiki has already closed it at this point
        $_SESSION[DOKU_COOKIE]['o365mail'] = ['state' => $state, 'verifier' => $verifier, 'time' => time()];
        session_write_close();

        send_redirect($helper->signIn()->startUrl($helper->redirectUri(), $state, $verifier));
    }

    /** The check moved in newer DokuWiki releases; support both */
    protected function isEmail(string $address): bool
    {
        if (class_exists('dokuwiki\\MailUtils')) return (bool)\dokuwiki\MailUtils::isValid($address);
        return (bool)mail_isvalid($address);
    }

    protected function test(string $to): void
    {
        if (!$this->isEmail($to)) {
            msg(hsc($this->getLang('badto')), -1);
            return;
        }
        $mail = new Mailer();
        $mail->to($to);
        $mail->subject('Test message');
        $mail->setBody("This is a test from @DOKUWIKIURL@\n\nIf you can read this, wiki mail is working.");
        $ok = $mail->send();
        msg(hsc($this->getLang($ok ? 'ok' : 'fail')), $ok ? 1 : -1);
    }

    /** @inheritdoc */
    public function html()
    {
        global $INPUT;
        $helper = $this->helper();

        echo '<h1>' . hsc($this->getLang('heading')) . '</h1>';
        echo '<p>' . hsc($this->getLang('redirect')) . '<br><code>' . hsc($helper->redirectUri()) . '</code></p>';
        if (!str_starts_with(DOKU_URL, 'https://')) {
            echo '<div class="notify">' . hsc($this->getLang('needhttps')) . '</div>';
        }
        if (!$helper->isConfigured()) {
            echo '<div class="info">' . hsc($this->getLang('needsettings')) . '</div>';
            return;
        }

        $signIn = $helper->signIn();
        $account = $signIn->account();
        $problem = $signIn->problem();

        $status = $account === '' ? $this->getLang('notconnected') : sprintf($this->getLang('connected'), $account);
        echo '<p>' . hsc($this->getLang('status')) . ' <strong>' . hsc($status) . '</strong>';
        if ($account !== '' && $helper->setting('sender') !== '') {
            echo '<br>' . hsc(sprintf($this->getLang('sendingas'), $helper->setting('sender')));
        }
        echo '</p>';
        if ($problem !== '') {
            echo '<div class="error">' . hsc($this->getLang('broken')) . '<br>'
                . hsc(sprintf($this->getLang('lasterror'), $problem)) . '</div>';
        }

        echo '<p>' . hsc($this->getLang('connecthelp')) . '</p>';
        echo $this->form('connect', $account === '' ? 'connect' : 'reconnect')->toHTML();
        if ($account === '') return;

        $form = $this->form('test', 'send', false);
        $form->addTextInput('to', $this->getLang('to'))->val($INPUT->post->str('to'));
        $form->addButton('submit', $this->getLang('send'))->attr('type', 'submit');
        echo '<hr>' . $form->toHTML();

        echo '<hr>' . $this->form('disconnect', 'disconnect')->toHTML();
    }

    protected function form(string $action, string $label, bool $button = true): Form
    {
        $form = new Form(['method' => 'post', 'action' => $this->helper()->adminUrl()]);
        $form->setHiddenField('o365mail', $action);
        if ($button) $form->addButton('submit', $this->getLang($label))->attr('type', 'submit');
        return $form;
    }
}
