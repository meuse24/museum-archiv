<?php
declare(strict_types=1);

// Als config/log.php auf dem Server ablegen. Das Ziel muss ausserhalb des
// Webverzeichnisses liegen und fuer den PHP-Benutzer beschreibbar sein.
return [
    // World4You erlaubt Web-PHP per open_basedir neben web/ nur tmp/.
    'file' => '/home/.sites/128/site639/tmp/museum-archiv-logs/museum-archiv.jsonl',
];
