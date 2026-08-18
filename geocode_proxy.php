<?php
/**
 * Nominatim proxy.
 *
 * OSM's Nominatim usage policy asks that applications identify themselves with
 * a User-Agent and stay inside its rate limits. The map calls the geocoder from
 * the BROWSER via JSONP, and a <script> tag cannot set a User-Agent header, so
 * those requests went out anonymously. An install that trips the limit gets
 * throttled or blocked, and the symptom is indistinguishable from a bug: empty
 * City/State and a blank popup bubble.
 *
 * Forwarding through PHP is the only place the header can be set. TicketsCAD v4
 * solves it the same way (see inc/geocode.php there, and its
 * `geocoding_user_agent` setting).
 *
 * This is deliberately NOT a general-purpose proxy:
 *   - it requires a logged-in session, so it is not an open relay
 *   - it will only ever call nominatim.openstreetmap.org
 *   - only the two endpoints the map uses are reachable
 *   - only known query parameters are forwarded
 *   - the JSONP callback name must match the geocoder's own pattern, so the
 *     response cannot be turned into arbitrary script
 */

error_reporting(E_ALL);
require_once __DIR__ . '/incs/functions.inc.php';
@session_start();

//	Same guard the ajax/ endpoints use.
if (!function_exists('secure_page') || !secure_page($_GET['session'] ?? '')) {
	header('HTTP/1.1 403 Forbidden');
	exit();
}

//	Endpoint allow-list. Never a caller-supplied URL or host.
$ep = (string) ($_GET['ep'] ?? '');
if (!in_array($ep, ['search', 'reverse'], true)) {
	header('HTTP/1.1 400 Bad Request');
	exit();
}

//	Parameter allow-list -- anything else is dropped rather than relayed.
$allowed = ['q', 'lat', 'lon', 'zoom', 'addressdetails', 'limit',
            'countrycodes', 'viewbox', 'bounded', 'accept-language'];
$fwd = [];
foreach ($allowed as $k) {
	if (isset($_GET[$k]) && $_GET[$k] !== '') {
		$fwd[$k] = (string) $_GET[$k];
	}
}
$fwd['format'] = 'json';

//	Identify this install. Configurable so an agency can put its own contact in.
$ua = trim((string) get_variable('geocoding_user_agent'));
if ($ua === '') {
	$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
	$ua = 'TicketsCAD/3 (+http://' . $host . ')';
}

$url = 'https://nominatim.openstreetmap.org/' . $ep . '?' . http_build_query($fwd);

$body = false;
$code = 0;
if (function_exists('curl_init')) {
	$ch = curl_init($url);
	curl_setopt_array($ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_USERAGENT      => $ua,
		CURLOPT_TIMEOUT        => 10,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_FOLLOWLOCATION => false,
	]);
	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
}

//	On failure hand back an empty result of the right SHAPE rather than
//	something the caller will read fields off and get undefined from.
if ($body === false || $code !== 200) {
	$body = ($ep === 'search') ? '[]' : '{}';
}

//	JSONP. The geocoder generates callback ids as _l_geocoder_<n>
//	(js/Control.Geocoder.js), so accept only that shape.
$cb = (string) ($_GET['json_callback'] ?? ($_GET['callback'] ?? ''));
if ($cb !== '' && preg_match('/^_l_geocoder_[0-9]{1,10}$/', $cb)) {
	header('Content-Type: application/javascript; charset=utf-8');
	echo $cb . '(' . $body . ');';
} else {
	header('Content-Type: application/json; charset=utf-8');
	echo $body;
}
