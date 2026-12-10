<?php

namespace App\Services\Shell;

/**
 * Builds commands that run inside a clean, interactive zsh, the same shell a new
 * terminal tab gets: ~/.zshrc puts Herd's PHP, composer, nvm and node on the PATH
 * and sets the HERD_PHP_*_INI_SCAN_DIR variables Herd's PHP binaries need.
 *
 * The environment is cleared first (`env -i`). The NativePHP runtime carries this
 * app's own Laravel variables (APP_KEY, DB_CONNECTION, ...), and Laravel's dotenv
 * never overrides a variable that already exists, so without the reset a command
 * run in another project could use this app's settings instead of that project's
 * .env: `migrate:fresh` against the wrong database.
 */
class LoginShell
{
    public const string SHELL = '/bin/zsh';

    /**
     * @return list<string>
     */
    public function command(string $script): array
    {
        $home = $this->homeDirectory();
        $user = $this->userName();

        return [
            '/usr/bin/env',
            '-i',
            'HOME='.$home,
            'USER='.$user,
            'LOGNAME='.$user,
            'SHELL='.self::SHELL,
            'LANG=en_US.UTF-8',
            'TERM=xterm-256color',
            'FORCE_COLOR=1',
            self::SHELL,
            '-ilc',
            $script,
        ];
    }

    public function homeDirectory(): string
    {
        $home = getenv('HOME');

        if (is_string($home) && $home !== '') {
            return $home;
        }

        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $entry = posix_getpwuid(posix_geteuid());

            if (is_array($entry)) {
                return $entry['dir'];
            }
        }

        return '/Users/'.$this->userName();
    }

    private function userName(): string
    {
        $user = getenv('USER');

        if (is_string($user) && $user !== '') {
            return $user;
        }

        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $entry = posix_getpwuid(posix_geteuid());

            if (is_array($entry)) {
                return $entry['name'];
            }
        }

        return get_current_user();
    }
}
