<?php

namespace dokuwiki\plugin\o365mail;

/**
 * Keeps the Office 365 sign-in on disk
 *
 * It is a .php file starting with exit(), so it shows nothing even if the data directory
 * is reachable from the web by mistake.
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class TokenStore
{
    protected const GUARD = "<?php exit(); ?>\n";

    public function __construct(protected string $file)
    {
    }

    public function load(): array
    {
        if (!is_readable($this->file)) return [];
        $raw = (string)file_get_contents($this->file);
        if (!str_starts_with($raw, self::GUARD)) return [];
        return json_decode(substr($raw, strlen(self::GUARD)), true) ?: [];
    }

    /**
     * Written to a private temporary file, then moved into place, so readers never see half a file
     */
    public function save(array $data): void
    {
        $tmp = $this->file . '.' . bin2hex(random_bytes(6)) . '.php';
        $old = umask(0077);
        $ok = @file_put_contents($tmp, self::GUARD . json_encode($data, JSON_THROW_ON_ERROR)) !== false
            && @rename($tmp, $this->file);
        umask($old);
        if (!$ok) {
            @unlink($tmp);
            throw new \RuntimeException('could not save the sign-in; check that the wiki data directory is writable');
        }
    }

    public function clear(): void
    {
        if (file_exists($this->file)) unlink($this->file);
    }
}
