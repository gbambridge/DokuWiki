<?php

namespace dokuwiki\plugin\o365mail;

/**
 * Sends one finished message over SMTP with STARTTLS and XOAUTH2
 *
 * Knows nothing about where the token comes from, so it can be replaced by another way of sending.
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class SmtpSender
{
    protected const TIMEOUT = 20;

    protected const HINTS = [
        'SmtpClientAuthentication is disabled' => 'Authenticated SMTP is switched off for the connected account or the tenant.',
        'security defaults' => 'Blocked by the tenant\'s security defaults policy.',
        'SendAsDenied' => 'The connected account needs "Send as" permission on the sending mailbox.',
        '5.7.60' => 'The connected account needs "Send as" permission on the sending mailbox.',
        '5.7.3' => 'Office 365 refused the sign-in. Check that Authenticated SMTP is on for the connected account.',
    ];

    /** @var resource */
    protected $socket;

    public function __construct(protected string $host, protected int $port, protected string $helo)
    {
    }

    /**
     * @param string $account account to sign in as
     * @param string $from address to send from; if it isn't the account's own, the account needs Send As permission
     * @param string $token OAuth access token
     * @param string[] $recipients bare addresses
     * @param string $mime complete message with CRLF line ends
     * @return string[] recipients the server refused, if it accepted at least one other
     */
    public function send(string $account, string $from, string $token, array $recipients, string $mime): array
    {
        $this->connect();
        try {
            $this->expect('220');
            $this->command("EHLO $this->helo", '250');
            $this->command('STARTTLS', '220');
            $tls = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (!@stream_socket_enable_crypto($this->socket, true, $tls)) {
                throw new \RuntimeException("could not make a secure connection to $this->host");
            }
            $this->command("EHLO $this->helo", '250');
            $this->authenticate($account, $token);
            $this->command("MAIL FROM:<$from>", '250');

            $refused = [];
            foreach ($recipients as $recipient) {
                $reply = $this->command("RCPT TO:<$recipient>");
                if ($reply[0] !== '2') $refused[$recipient] = $reply;
            }
            if (count($refused) === count($recipients)) {
                throw new \RuntimeException($this->explain(reset($refused) ?: 'no recipients'));
            }

            $this->command('DATA', '354');
            // a line starting with a dot must have it doubled
            $this->write(preg_replace('/^\./m', '..', rtrim($mime, "\r\n")) . "\r\n.\r\n");
            $this->expect('250');
            // the message is accepted now, so a problem while saying goodbye doesn't matter
            @fwrite($this->socket, "QUIT\r\n");
            return array_keys($refused);
        } finally {
            fclose($this->socket);
        }
    }

    protected function connect(): void
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $this->host,
            'verify_peer' => true,
            'verify_peer_name' => true,
        ]]);
        $address = "tcp://$this->host:$this->port";
        $socket = @stream_socket_client($address, $no, $error, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new \RuntimeException(
                "could not connect to $this->host on port $this->port ($error). The web host may be blocking that port"
            );
        }
        stream_set_timeout($socket, self::TIMEOUT);
        $this->socket = $socket;
    }

    protected function authenticate(string $account, string $token): void
    {
        $this->command('AUTH XOAUTH2', '334');
        $reply = $this->command(base64_encode("user=$account\1auth=Bearer $token\1\1"));
        // some servers send details first and give the real answer after an empty line
        if (str_starts_with($reply, '334')) $reply = $this->command('');
        if (!str_starts_with($reply, '235')) {
            throw new \RuntimeException($this->explain($reply));
        }
    }

    protected function command(string $line, string $expected = ''): string
    {
        $this->write($line . "\r\n");
        return $this->expect($expected);
    }

    protected function write(string $data): void
    {
        while ($data !== '') {
            $sent = @fwrite($this->socket, $data);
            if (!$sent) throw new \RuntimeException("lost the connection to $this->host");
            $data = substr($data, $sent);
        }
    }

    /**
     * Read a complete reply, which may span several lines
     */
    protected function expect(string $code): string
    {
        $reply = '';
        do {
            $line = fgets($this->socket, 4096);
            if ($line === false) throw new \RuntimeException("no answer from $this->host");
            $reply .= $line;
        } while (isset($line[3]) && $line[3] === '-');
        $reply = trim($reply);
        if ($code !== '' && !str_starts_with($reply, $code)) {
            throw new \RuntimeException($this->explain($reply));
        }
        return $reply;
    }

    protected function explain(string $reply): string
    {
        foreach (self::HINTS as $text => $hint) {
            if (stripos($reply, $text) !== false) return "$hint [$reply]";
        }
        return "$this->host answered: $reply";
    }
}
