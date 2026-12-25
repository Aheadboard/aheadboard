<?php
/*
 * Liefert den One-Pager als PDF aus und zaehlt den Abruf.
 *
 * Die oeffentliche Adresse bleibt /AheadBoard-OnePager-Andre-Sauer.pdf; die
 * .htaccess leitet sie intern hierher. Gezaehlt wird serverseitig, damit auch
 * weitergeleitete Direktlinks erfasst werden. Festgehalten werden nur Tag und
 * Pruefsumme, wie bei der Reichweitenmessung (mess.php). Ein Fehler beim
 * Zaehlen darf den Download nie stoeren.
 *
 * Neue Fassung des One-Pagers: dokumente/onepager.pdf ersetzen.
 */

declare(strict_types=1);

const DOKUMENT = __DIR__ . '/dokumente/onepager.pdf';
const ABLAGE   = __DIR__ . '/mess-daten';
const DATEINAME = 'AheadBoard-OnePager-Andre-Sauer.pdf';

$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($methode !== 'GET' && $methode !== 'HEAD') {
    http_response_code(405);
    exit;
}
if (!is_file(DOKUMENT)) {
    http_response_code(404);
    exit;
}

function zaehle(): void
{
    if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') {
        return;
    }
    $kennung = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($kennung === '' || preg_match('~bot|crawl|spider|slurp|headless|monitor|preview|scrape|curl|wget|python|http-client~i', $kennung)) {
        return;
    }
    if (!is_dir(ABLAGE)) {
        @mkdir(ABLAGE, 0750, true);
    }
    if (!is_dir(ABLAGE) || !is_writable(ABLAGE)) {
        return;
    }
    if (!is_file(ABLAGE . '/.htaccess')) {
        @file_put_contents(ABLAGE . '/.htaccess', "Require all denied\n");
    }
    $tag    = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $datei  = ABLAGE . '/.schluessel-' . $tag;
    $zufall = @file_get_contents($datei);
    if (!is_string($zufall) || strlen($zufall) !== 64) {
        $zufall = bin2hex(random_bytes(32));
        @file_put_contents($datei, $zufall, LOCK_EX);
        @chmod($datei, 0600);
    }
    $geraet = substr(hash('sha256', $zufall . ($_SERVER['REMOTE_ADDR'] ?? '') . $kennung), 0, 16);
    @file_put_contents(ABLAGE . '/' . $tag . '.ndjson', json_encode(['tag' => $tag, 'download' => 'onepager', 'geraet' => $geraet]) . "\n", FILE_APPEND | LOCK_EX);
}

if ($methode === 'GET') {
    zaehle();
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . DATEINAME . '"');
header('Content-Length: ' . filesize(DOKUMENT));
header('Cache-Control: no-store');
readfile(DOKUMENT);
