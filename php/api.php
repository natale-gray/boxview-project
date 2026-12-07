<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/data.php';

start_app_session();

function json_response($body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function request_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false) {
        throw new RuntimeException('Could not read the request body.');
    }
    if (trim($raw) === '') {
        return [];
    }
    $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($body)) {
        app_error(400, 'Invalid JSON body');
    }
    return $body;
}

function is_json_list(array $value): bool
{
    return $value === [] || array_keys($value) === range(0, count($value) - 1);
}

function current_person_id(): ?int
{
    return isset($_SESSION['personID']) ? (int) $_SESSION['personID'] : null;
}

function google_redirect_uri(): string
{
    return getenv('GOOGLE_REDIRECT_URI') ?: 'http://localhost:3000/api/auth/google/callback';
}

function google_state_cookie_path(): string
{
    $path = parse_url(google_redirect_uri(), PHP_URL_PATH);
    if (is_string($path) && str_ends_with($path, '/callback')) {
        return substr($path, 0, -strlen('/callback'));
    }
    return '/api/auth/google';
}

function app_frontend_path(): string
{
    $path = parse_url(google_redirect_uri(), PHP_URL_PATH);
    $scriptPath = '/php/api.php';
    $position = is_string($path) ? strrpos($path, $scriptPath) : false;
    if ($position !== false) {
        return substr($path, 0, $position) . '/public/';
    }
    return '/';
}

function require_person_id(): int
{
    $personID = current_person_id();
    if ($personID === null || $personID <= 0) {
        app_error(401, 'Please sign in to continue');
    }
    return $personID;
}

function destroy_app_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

function redirect_auth_failure(string $stage = 'unknown', ?string $detail = null): void
{
    $params = [
        'authError' => 'google',
        'authStage' => $stage,
    ];
    if ($detail !== null && preg_match('/^[a-z0-9_-]{1,64}$/iD', $detail)) {
        $params['authDetail'] = $detail;
    }
    header('Location: ' . app_frontend_path() . '?' . http_build_query($params) . '#/home', true, 302);
    exit;
}

function set_oauth_state_cookie(string $state, int $expires): void
{
    $secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    setcookie('boxview_oauth_state', $state, [
        'expires' => $expires,
        'path' => google_state_cookie_path(),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

final class GoogleOAuthRequestException extends RuntimeException
{
    public int $httpStatus;
    public string $googleError;

    public function __construct(int $httpStatus, string $googleError)
    {
        parent::__construct('Google OAuth request failed with HTTP ' . $httpStatus . ' (' . $googleError . ').');
        $this->httpStatus = $httpStatus;
        $this->googleError = $googleError;
    }
}

function google_json_request(string $url, ?array $form = null): array
{
    $status = 0;
    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize the Google OAuth request.');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if ($form !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($form);
            $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
        }
        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            throw new RuntimeException('Could not configure the Google OAuth request.');
        }

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlErrorNumber = curl_errno($handle);
        $failed = $response === false;
        curl_close($handle);
        if ($failed) {
            throw new RuntimeException('Google OAuth transport request failed (cURL ' . $curlErrorNumber . ').');
        }
    } else {
        $headers = ['Accept: application/json'];
        $httpOptions = [
            'method' => $form === null ? 'GET' : 'POST',
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
        ];
        if ($form !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $httpOptions['content'] = http_build_query($form);
        }
        $httpOptions['header'] = implode("\r\n", $headers);
        $context = stream_context_create([
            'http' => $httpOptions,
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);
        set_error_handler(static function (
            int $severity,
            string $message,
            string $file,
            int $line
        ): bool {
            return ($severity & E_WARNING) !== 0;
        }, E_WARNING);
        try {
            $response = file_get_contents($url, false, $context);
            $responseHeaders = isset($http_response_header) && is_array($http_response_header)
                ? $http_response_header
                : [];
        } finally {
            restore_error_handler();
        }
        if ($response === false) {
            throw new RuntimeException('Google OAuth stream request failed.');
        }
        foreach ($responseHeaders as $responseHeader) {
            if (preg_match('#^HTTP/\S+\s+([0-9]{3})#', $responseHeader, $match)) {
                $status = (int) $match[1];
            }
        }
    }

    if ($status < 200 || $status >= 300) {
        $errorBody = json_decode($response, true);
        $providerError = is_array($errorBody) && is_string($errorBody['error'] ?? null)
            ? $errorBody['error']
            : '';
        $errorCode = preg_match('/^[a-z0-9_-]{1,64}$/iD', $providerError)
            ? $providerError
            : 'unknown';
        throw new GoogleOAuthRequestException($status, $errorCode);
    }

    $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new RuntimeException('Google returned an invalid OAuth response.');
    }
    return $decoded;
}

function google_oauth_start(): void
{
    $clientID = getenv('GOOGLE_CLIENT_ID') ?: '';
    $redirectURI = google_redirect_uri();
    if ($clientID === '' || (getenv('GOOGLE_CLIENT_SECRET') ?: '') === '') {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Google sign-in is not configured. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET.';
        exit;
    }

    $state = bin2hex(random_bytes(32));
    $_SESSION['oauthState'] = $state;
    $_SESSION['oauthStateExpires'] = time() + 600;
    set_oauth_state_cookie($state, time() + 600);

    $query = http_build_query([
        'client_id' => $clientID,
        'redirect_uri' => $redirectURI,
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'access_type' => 'online',
        'prompt' => 'select_account',
        'state' => $state,
    ]);
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $query, true, 302);
    exit;
}

function google_oauth_callback(): void
{
    $state = isset($_GET['state']) && is_string($_GET['state']) ? $_GET['state'] : '';
    $savedState = $_SESSION['oauthState'] ?? '';
    $expires = (int) ($_SESSION['oauthStateExpires'] ?? 0);
    unset($_SESSION['oauthState'], $_SESSION['oauthStateExpires']);
    set_oauth_state_cookie('', time() - 3600);

    $cookieState = $_COOKIE['boxview_oauth_state'] ?? '';
    if (!is_string($savedState) || $savedState === '' || $expires <= time()
        || $state === '' || !hash_equals($savedState, $state)
        || !is_string($cookieState) || !hash_equals($savedState, $cookieState)) {
        redirect_auth_failure('state');
    }
    if (!empty($_GET['error']) || !isset($_GET['code']) || !is_string($_GET['code'])
        || strlen($_GET['code']) > 4096) {
        redirect_auth_failure('provider');
    }

    $clientID = getenv('GOOGLE_CLIENT_ID') ?: '';
    $clientSecret = getenv('GOOGLE_CLIENT_SECRET') ?: '';
    if ($clientID === '' || $clientSecret === '') {
        redirect_auth_failure('config');
    }

    $failureStage = 'token';
    try {
        $tokens = google_json_request('https://oauth2.googleapis.com/token', [
            'code' => $_GET['code'],
            'client_id' => $clientID,
            'client_secret' => $clientSecret,
            'redirect_uri' => google_redirect_uri(),
            'grant_type' => 'authorization_code',
        ]);
        if (empty($tokens['id_token']) || !is_string($tokens['id_token'])) {
            redirect_auth_failure('token');
        }

        $failureStage = 'identity';
        $claims = google_json_request(
            'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($tokens['id_token'])
        );
        $issuerValid = in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true);
        $emailVerified = ($claims['email_verified'] ?? false) === true
            || ($claims['email_verified'] ?? '') === 'true';
        if (($claims['aud'] ?? '') !== $clientID
            || !$issuerValid
            || (int) ($claims['exp'] ?? 0) <= time()
            || empty($claims['sub'])
            || empty($claims['email'])
            || !$emailVerified) {
            redirect_auth_failure('identity');
        }

        $failureStage = 'account';
        $user = app_store_write(function (&$store) use ($claims) {
            return app_find_or_create_google_user($store, [
                'email' => $claims['email'],
                'googleID' => $claims['sub'],
                'firstName' => $claims['given_name'] ?? '',
                'lastName' => $claims['family_name'] ?? '',
                'profilePictureURL' => $claims['picture'] ?? null,
            ]);
        });
        session_regenerate_id(true);
        $_SESSION['personID'] = (int) $user['personID'];
        header('Location: ' . app_frontend_path() . '#/discover', true, 302);
        exit;
    } catch (Throwable $error) {
        error_log('Google OAuth callback failed at ' . $failureStage . ': ' . $error->getMessage());
        $detail = $error instanceof GoogleOAuthRequestException
            ? $error->googleError
            : ($failureStage === 'token' ? 'transport_or_server' : null);
        redirect_auth_failure($failureStage, $detail);
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = $_SERVER['PATH_INFO'] ?? null;
if (!is_string($path) || $path === '') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
}
$path = is_string($path) ? $path : '/';
$personID = current_person_id();

try {
    if ($method === 'GET' && $path === '/api/auth/me') {
        $user = $personID === null
            ? null
            : app_store_read(function ($store) use ($personID) {
                return app_get_auth_user($store, $personID);
            });
        json_response(['user' => $user]);
    }

    if ($method === 'GET' && $path === '/api/auth/google/start') {
        google_oauth_start();
    }
    if ($method === 'GET' && $path === '/api/auth/google/callback') {
        google_oauth_callback();
    }
    if ($method === 'POST' && $path === '/api/auth/logout') {
        destroy_app_session();
        json_response(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/genres') {
        json_response(app_store_read(function ($store) {
            return app_get_genres($store);
        }));
    }
    if ($method === 'GET' && $path === '/api/movies') {
        json_response(app_store_read(function ($store) {
            return app_search_movies($store, $_GET);
        }));
    }
    if ($method === 'GET' && preg_match('#^/api/movies/([0-9]+)/reviews$#', $path, $match)) {
        $movieID = (int) $match[1];
        $reviews = app_store_read(function ($store) use ($movieID, $personID) {
            $items = app_get_movie_reviews($store, $movieID);
            foreach ($items as &$review) {
                $review['isMine'] = $personID !== null && (int) $review['personID'] === $personID;
            }
            unset($review);
            return $items;
        });
        json_response($reviews);
    }
    if ($method === 'POST' && preg_match('#^/api/movies/([0-9]+)/reviews$#', $path, $match)) {
        $personID = require_person_id();
        $movieID = (int) $match[1];
        $body = request_json();
        if (!isset($body['rating']) || !is_numeric($body['rating'])) {
            app_error(400, 'Rating must be 0.5 to 5 in half-star steps');
        }
        $rating = (float) $body['rating'];
        if ($rating < 0.5 || $rating > 5 || floor($rating * 2) !== $rating * 2) {
            app_error(400, 'Rating must be 0.5 to 5 in half-star steps');
        }
        $comment = $body['comment'] ?? '';
        if (!is_scalar($comment)) {
            app_error(400, 'Comment must be text');
        }
        $comment = substr(trim((string) $comment), 0, 2000);
        app_store_write(function (&$store) use ($personID, $movieID, $rating, $comment) {
            app_add_or_update_review($store, $personID, $movieID, $rating, $comment !== '' ? $comment : null);
        });
        json_response(['ok' => true]);
    }
    if ($method === 'DELETE' && preg_match('#^/api/reviews/([0-9]+)$#', $path, $match)) {
        $personID = require_person_id();
        $reviewID = (int) $match[1];
        $deleted = app_store_write(function (&$store) use ($personID, $reviewID) {
            return app_delete_review($store, $reviewID, $personID);
        });
        if (!$deleted) {
            app_error(404, 'Review not found');
        }
        json_response(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/users/me') {
        $personID = require_person_id();
        $user = app_store_read(function ($store) use ($personID) {
            return app_get_user($store, $personID, $personID);
        });
        if ($user === null) {
            app_error(404, 'User not found');
        }
        json_response($user);
    }
    if ($method === 'PATCH' && $path === '/api/users/me') {
        $personID = require_person_id();
        $body = request_json();
        app_store_write(function (&$store) use ($personID, $body) {
            app_update_user($store, $personID, $body);
        });
        json_response(['ok' => true]);
    }
    if ($method === 'DELETE' && $path === '/api/users/me') {
        $personID = require_person_id();
        app_store_write(function (&$store) use ($personID) {
            app_delete_user($store, $personID);
        });
        destroy_app_session();
        json_response(['ok' => true]);
    }

    if (preg_match('#^/api/users/([^/]+)/reviews$#', $path, $match) && $method === 'GET') {
        $userSegment = $match[1];
        $userID = $userSegment === 'me' ? require_person_id() : (ctype_digit($userSegment) ? (int) $userSegment : 0);
        if ($userID <= 0) {
            app_error(404, 'User not found');
        }
        json_response(app_store_read(function ($store) use ($userID) {
            return app_get_user_reviews($store, $userID);
        }));
    }

    if ($method === 'GET' && $path === '/api/users/search') {
        $viewerID = require_person_id();
        $query = trim((string) ($_GET['q'] ?? ''));

        if (strlen($query) > 50) {
            app_error(400, 'Search must be 50 characters or fewer');
        }

        json_response(app_store_read(function ($store) use ($query, $viewerID) {
            return app_search_users($store, $query, $viewerID);
        }));
    }
    
    if (preg_match('#^/api/users/([^/]+)/lists$#', $path, $match) && $method === 'GET') {
        $userSegment = $match[1];
        $userID = $userSegment === 'me' ? require_person_id() : (ctype_digit($userSegment) ? (int) $userSegment : 0);
        if ($userID <= 0) {
            app_error(404, 'User not found');
        }
        json_response(app_store_read(function ($store) use ($userID) {
            return app_get_user_lists($store, $userID);
        }));
    }
    if (preg_match('#^/api/users/([0-9]+)/follow$#', $path, $match)
        && in_array($method, ['POST', 'DELETE'], true)) {
        $personID = require_person_id();
        $targetID = (int) $match[1];
        if ($method === 'POST') {
            app_store_write(function (&$store) use ($personID, $targetID) {
                app_follow($store, $personID, $targetID);
            });
        } else {
            app_store_write(function (&$store) use ($personID, $targetID) {
                app_unfollow($store, $personID, $targetID);
            });
        }
        json_response(['ok' => true]);
    }
    if (preg_match('#^/api/users/([^/]+)/(followers|following)$#', $path, $match) && $method === 'GET') {
        $userSegment = $match[1];
        $userID = $userSegment === 'me' ? require_person_id() : (ctype_digit($userSegment) ? (int) $userSegment : 0);
        if ($userID <= 0) {
            app_error(404, 'User not found');
        }
        $followers = $match[2] === 'followers';
        json_response(app_store_read(function ($store) use ($userID, $personID, $followers) {
            return app_get_connections($store, $userID, $personID, $followers);
        }));
    }
    if ($method === 'GET' && preg_match('#^/api/users/([^/]+)$#', $path, $match)) {
        $userSegment = $match[1];
        $userID = $userSegment === 'me' ? require_person_id() : (ctype_digit($userSegment) ? (int) $userSegment : 0);
        if ($userID <= 0) {
            app_error(404, 'User not found');
        }
        $user = app_store_read(function ($store) use ($userID, $personID) {
            return app_get_user($store, $userID, $personID);
        });
        if ($user === null) {
            app_error(404, 'User not found');
        }
        json_response($user);
    }

    if (preg_match('#^/api/movies/([0-9]+)/lists$#', $path, $match)
        && in_array($method, ['GET', 'PUT'], true)) {
        $personID = require_person_id();
        $movieID = (int) $match[1];
        if ($method === 'GET') {
            json_response(app_store_read(function ($store) use ($movieID, $personID) {
                return app_get_movie_lists($store, $movieID, $personID);
            }));
        }
        $body = request_json();
        if (!isset($body['listIDs']) || !is_array($body['listIDs']) || !is_json_list($body['listIDs'])) {
            app_error(400, 'listIDs must be an array');
        }
        app_store_write(function (&$store) use ($movieID, $personID, $body) {
            if (app_find_movie($store, $movieID) === null) {
                app_error(404, 'Movie not found');
            }
            app_set_movie_lists($store, $movieID, $personID, $body['listIDs']);
        });
        json_response(['ok' => true]);
    }

    if (strpos($path, '/api/lists') === 0) {
        $personID = require_person_id();
        if ($method === 'POST' && $path === '/api/lists') {
            $body = request_json();
            $listID = app_store_write(function (&$store) use ($personID, $body) {
                return app_create_list($store, $personID, $body['name'] ?? null);
            });
            json_response(['listID' => $listID]);
        }
        if (preg_match('#^/api/lists/([0-9]+)$#', $path, $match)) {
            $listID = (int) $match[1];
            if ($method === 'GET') {
                json_response(app_store_read(function ($store) use ($listID, $personID) {
                    return app_get_list($store, $listID, $personID);
                }));
            }
            if ($method === 'PATCH') {
                $body = request_json();
                app_store_write(function (&$store) use ($listID, $personID, $body) {
                    app_rename_list($store, $listID, $personID, $body['name'] ?? null);
                });
                json_response(['ok' => true]);
            }
            if ($method === 'DELETE') {
                app_store_write(function (&$store) use ($listID, $personID) {
                    app_delete_list($store, $listID, $personID);
                });
                json_response(['ok' => true]);
            }
        }
        if ($method === 'DELETE' && preg_match('#^/api/lists/([0-9]+)/movies/([0-9]+)$#', $path, $match)) {
            $listID = (int) $match[1];
            $movieID = (int) $match[2];
            app_store_write(function (&$store) use ($listID, $movieID, $personID) {
                app_remove_from_list($store, $listID, $movieID, $personID);
            });
            json_response(['ok' => true]);
        }
        app_error(404, 'Not found');
    }

    if ($method === 'GET' && preg_match('#^/api/movies/([0-9]+)$#', $path, $match)) {
        $movie = app_store_read(function ($store) use ($match) {
            return app_get_movie($store, (int) $match[1]);
        });
        if ($movie === null) {
            app_error(404, 'Movie not found');
        }
        json_response($movie);
    }

    app_error(404, 'Not found');
} catch (AppError $error) {
    json_response(['error' => $error->getMessage()], $error->status);
} catch (JsonException $error) {
    json_response(['error' => 'Invalid JSON'], 400);
} catch (Throwable $error) {
    error_log('BoxView API error: ' . $error->getMessage());
    json_response(['error' => 'Server error'], 500);
}
