<?php

class AppError extends RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function app_error(int $status, string $message): void
{
    throw new AppError($status, $message);
}

function app_find_user(array $store, int $personID): ?array
{
    foreach ($store['users'] as $user) {
        if ((int) $user['personID'] === $personID) {
            return $user;
        }
    }
    return null;
}

function app_find_movie(array $store, int $movieID): ?array
{
    foreach ($store['movies'] as $movie) {
        if ((int) $movie['movieID'] === $movieID) {
            return $movie;
        }
    }
    return null;
}

function app_normalize($value): string
{
    return strtolower(trim(app_query_string($value)));
}

function app_query_string($value): string
{
    if (is_array($value)) {
        return implode(',', array_map('strval', $value));
    }
    return is_scalar($value) ? (string) $value : '';
}

function app_get_genres(array $store): array
{
    $genres = [];
    foreach ($store['movies'] as $movie) {
        foreach ($movie['genres'] as $genre) {
            $genres[$genre] = true;
        }
    }
    $result = array_keys($genres);
    sort($result, SORT_STRING | SORT_FLAG_CASE);
    return $result;
}

function app_search_movies(array $store, array $filters): array
{
    $q = app_normalize($filters['q'] ?? '');
    $genre = app_normalize($filters['genre'] ?? '');
    $actor = app_normalize($filters['actor'] ?? '');
    $director = app_normalize($filters['director'] ?? '');
    $hasYear = array_key_exists('year', $filters) && $filters['year'] !== null && $filters['year'] !== '';
    $year = $hasYear && is_numeric($filters['year']) ? (int) $filters['year'] : null;
    $hasMovieID = array_key_exists('movieID', $filters);
    $movieID = $hasMovieID && is_numeric($filters['movieID']) ? (int) $filters['movieID'] : null;
    $limitValue = isset($filters['limit']) && is_numeric($filters['limit']) ? (int) $filters['limit'] : 50;
    $limit = min(max($limitValue ?: 50, 1), 100);

    $movies = array_values(array_filter($store['movies'], function ($movie) use (
        $q, $genre, $actor, $director, $hasYear, $year, $hasMovieID, $movieID
    ) {
        if ($q !== '' && strpos(app_normalize($movie['title']), $q) === false) {
            return false;
        }
        if ($hasMovieID && ((int) $movie['movieID'] !== $movieID)) {
            return false;
        }
        if ($genre !== '') {
            $hasGenre = false;
            foreach ($movie['genres'] as $value) {
                if (app_normalize($value) === $genre) {
                    $hasGenre = true;
                    break;
                }
            }
            if (!$hasGenre) {
                return false;
            }
        }
        if ($hasYear && ($year === null || (int) $movie['yearReleased'] !== $year)) {
            return false;
        }
        if ($actor !== '' && !array_filter($movie['cast'], function ($value) use ($actor) {
            return strpos(app_normalize($value), $actor) !== false;
        })) {
            return false;
        }
        if ($director !== '' && !array_filter($movie['directors'], function ($value) use ($director) {
            return strpos(app_normalize($value), $director) !== false;
        })) {
            return false;
        }
        return true;
    }));

    $reviewCounts = [];
    foreach ($store['reviews'] as $review) {
        $movieID = (int) $review['movieID'];
        $reviewCounts[$movieID] = ($reviewCounts[$movieID] ?? 0) + 1;
    }

    foreach ($movies as &$movie) {
        $movieID = (int) $movie['movieID'];
        $movie['averageRating'] = app_recalculate_movie($store, $movieID);
        $movie['reviewCount'] = $reviewCounts[$movieID] ?? 0;
    }
    unset($movie);

    usort($movies, function ($a, $b) {
        $ratingA = $a['averageRating'] ?? null;
        $ratingB = $b['averageRating'] ?? null;
        if ($ratingA === null && $ratingB !== null) {
            return 1;
        }
        if ($ratingA !== null && $ratingB === null) {
            return -1;
        }
        if ($ratingA !== null && $ratingB !== null && (float) $ratingA !== (float) $ratingB) {
            return (float) $ratingB <=> (float) $ratingA;
        }
        return strcasecmp($a['title'], $b['title']);
    });

    return array_slice($movies, 0, $limit);
}

function app_get_movie(array $store, int $movieID): ?array
{
    $movie = app_find_movie($store, $movieID);
    if ($movie !== null) {
        $movie['averageRating'] = app_recalculate_movie($store, $movieID);
    }
    return $movie;
}

function app_get_auth_user(array $store, int $personID): ?array
{
    $user = app_find_user($store, $personID);
    if ($user === null) {
        return null;
    }
    return [
        'personID' => $user['personID'],
        'username' => $user['username'],
        'firstName' => $user['firstName'],
        'lastName' => $user['lastName'],
        'email' => $user['email'],
    ];
}

function app_find_or_create_google_user(array &$store, array $profile): array
{
    $email = strtolower(trim((string) $profile['email']));
    $googleID = trim((string) ($profile['googleID'] ?? ''));
    foreach ($store['users'] as $index => $user) {
        if ($googleID !== '' && ($user['googleID'] ?? null) === $googleID) {
            return app_get_auth_user($store, (int) $user['personID']);
        }
        if (strtolower($user['email']) === $email) {
            if ($googleID !== '' && empty($user['googleID'])) {
                $store['users'][$index]['googleID'] = $googleID;
            }
            return app_get_auth_user($store, (int) $user['personID']);
        }
    }

    $base = preg_replace('/[^a-z0-9_]+/i', '_', explode('@', $email)[0]);
    $base = trim(substr($base, 0, 40), '_');
    if ($base === '') {
        $base = 'boxview_user';
    }
    $username = $base;
    $suffix = 2;
    while (true) {
        $taken = false;
        foreach ($store['users'] as $user) {
            if (strtolower($user['username']) === strtolower($username)) {
                $taken = true;
                break;
            }
        }
        if (!$taken) {
            break;
        }
        $tail = (string) $suffix++;
        $username = substr($base, 0, max(1, 50 - strlen($tail))) . $tail;
    }

    if (isset($store['next']['personID'])) {
        $personID = (int) $store['next']['personID'];
    } else {
        $personID = 0;
        foreach ($store['users'] as $user) {
            $personID = max($personID, (int) $user['personID']);
        }
        $personID++;
    }
    $store['next']['personID'] = $personID + 1;
    $firstName = trim((string) ($profile['firstName'] ?? ''));
    $lastName = trim((string) ($profile['lastName'] ?? ''));
    $picture = $profile['profilePictureURL'] ?? null;
    if (!is_string($picture) || !preg_match('/^https:\/\/\S+$/i', $picture)) {
        $picture = null;
    }
    $store['users'][] = [
        'personID' => $personID,
        'googleID' => $googleID !== '' ? $googleID : null,
        'username' => $username,
        'firstName' => substr($firstName !== '' ? $firstName : $username, 0, 150),
        'lastName' => substr($lastName, 0, 150),
        'bio' => '',
        'email' => $email,
        'phoneNumber' => '',
        'birthday' => null,
        'profilePictureURL' => $picture,
    ];

    foreach (['Favorites', 'Watch Later'] as $name) {
        $store['lists'][] = [
            'listID' => $store['next']['listID']++,
            'personID' => $personID,
            'listName' => $name,
        ];
    }

    return app_get_auth_user($store, $personID);
}

function app_get_user(array $store, int $personID, ?int $viewerID): ?array
{
    $user = app_find_user($store, $personID);
    if ($user === null) {
        return null;
    }

    $isFollowing = false;
    $followers = 0;
    $following = 0;
    foreach ($store['follows'] as $pair) {
        if ((int) $pair[1] === $personID) {
            $followers++;
        }
        if ((int) $pair[0] === $personID) {
            $following++;
        }
        if ($viewerID !== null && (int) $pair[0] === $viewerID && (int) $pair[1] === $personID) {
            $isFollowing = true;
        }
    }
    $reviewCount = count(array_filter($store['reviews'], function ($review) use ($personID) {
        return (int) $review['personID'] === $personID;
    }));
    $isMe = $viewerID !== null && $personID === $viewerID;
    $result = [
        'personID' => $user['personID'],
        'username' => $user['username'],
        'firstName' => $user['firstName'],
        'lastName' => $user['lastName'],
        'bio' => $user['bio'],
        'profilePictureURL' => $user['profilePictureURL'],
        'reviewCount' => $reviewCount,
        'followers' => $followers,
        'following' => $following,
        'isMe' => $isMe,
        'isFollowing' => $isFollowing,
    ];
    if ($isMe) {
        $result['email'] = $user['email'];
        $result['phoneNumber'] = $user['phoneNumber'];
        $result['birthday'] = $user['birthday'];
    }
    return $result;
}

function app_text_field(array $fields, string $key, int $max, bool $required, string $label): ?string
{
    if (!array_key_exists($key, $fields)) {
        return null;
    }
    $value = $fields[$key];
    if ($value !== null && !is_scalar($value)) {
        app_error(400, $label . ' must be text');
    }
    $value = trim((string) ($value ?? ''));
    if ($required && $value === '') {
        app_error(400, $label . ' is required');
    }
    if (strlen($value) > $max) {
        app_error(400, $label . ' is too long (max ' . $max . ' characters)');
    }
    return $value;
}

function app_update_user(array &$store, int $personID, array $fields): void
{
    $userIndex = null;
    foreach ($store['users'] as $index => $user) {
        if ((int) $user['personID'] === $personID) {
            $userIndex = $index;
            break;
        }
    }
    if ($userIndex === null) {
        app_error(404, 'User not found');
    }

    $next = [];
    foreach ([
        'username' => [50, true, 'Username'],
        'firstName' => [150, true, 'First name'],
        'lastName' => [150, false, 'Last name'],
        'bio' => [250, false, 'About me'],
        'email' => [255, true, 'Email'],
        'phoneNumber' => [50, false, 'Phone number'],
    ] as $key => [$max, $required, $label]) {
        $value = app_text_field($fields, $key, $max, $required, $label);
        if ($value !== null) {
            $next[$key] = $value;
        }
    }

    if (isset($next['email']) && !preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $next['email'])) {
        app_error(400, 'Enter a valid email address');
    }
    foreach ($store['users'] as $user) {
        if ((int) $user['personID'] === $personID) {
            continue;
        }
        if (isset($next['username']) && strtolower($user['username']) === strtolower($next['username'])) {
            app_error(409, 'That username is taken');
        }
        if (isset($next['email']) && strtolower($user['email']) === strtolower($next['email'])) {
            app_error(409, 'That email is already in use');
        }
    }

    if (array_key_exists('birthday', $fields)) {
        if ($fields['birthday'] !== null && !is_scalar($fields['birthday'])) {
            app_error(400, 'Birthday must be text');
        }
        $birthday = trim((string) ($fields['birthday'] ?? ''));
        if ($birthday === '') {
            $next['birthday'] = null;
        } else {
            $date = DateTime::createFromFormat('!Y-m-d', $birthday);
            $dateErrors = DateTime::getLastErrors();
            if (!$date
                || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
                || $date->format('Y-m-d') !== $birthday
                || $date > new DateTime('today')) {
                app_error(400, 'Enter a valid birthday');
            }
            $next['birthday'] = $birthday;
        }
    }

    if (array_key_exists('profilePictureURL', $fields)) {
        if ($fields['profilePictureURL'] !== null && !is_scalar($fields['profilePictureURL'])) {
            app_error(400, 'Picture must be an http(s) link');
        }
        $picture = trim((string) ($fields['profilePictureURL'] ?? ''));
        if ($picture !== '') {
            $parts = parse_url($picture);
            if (!filter_var($picture, FILTER_VALIDATE_URL)
                || !is_array($parts)
                || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
                app_error(400, 'Picture must be an http(s) link');
            }
            $next['profilePictureURL'] = $picture;
        } else {
            $next['profilePictureURL'] = null;
        }
    }

    $store['users'][$userIndex] = array_merge($store['users'][$userIndex], $next);
}

function app_recalculate_movie(array $store, int $movieID): ?float
{
    $movie = app_find_movie($store, $movieID);
    if ($movie === null) {
        return null;
    }

    $ratingTotal = 0.0;
    $ratingCount = 0;

    $originalRating = $movie['averageRating'] ?? null;
    if ($originalRating !== null) {
        $ratingTotal += (float) $originalRating;
        $ratingCount++;
    }

    foreach ($store['reviews'] as $review) {
        if ((int) $review['movieID'] === $movieID) {
            $ratingTotal += (float) $review['rating'];
            $ratingCount++;
        }
    }

    return $ratingCount > 0
        ? round($ratingTotal / $ratingCount, 2)
        : null;
}

function app_delete_user(array &$store, int $personID): void
{
    if (app_find_user($store, $personID) === null) {
        app_error(404, 'User not found');
    }
    $affectedMovies = [];
    foreach ($store['reviews'] as $review) {
        if ((int) $review['personID'] === $personID) {
            $affectedMovies[(int) $review['movieID']] = true;
        }
    }
    $listIDs = [];
    foreach ($store['lists'] as $list) {
        if ((int) $list['personID'] === $personID) {
            $listIDs[(int) $list['listID']] = true;
        }
    }
    $store['reviews'] = array_values(array_filter($store['reviews'], function ($review) use ($personID) {
        return (int) $review['personID'] !== $personID;
    }));
    $store['lists'] = array_values(array_filter($store['lists'], function ($list) use ($personID) {
        return (int) $list['personID'] !== $personID;
    }));
    $store['listMovies'] = array_values(array_filter($store['listMovies'], function ($item) use ($listIDs) {
        return !isset($listIDs[(int) $item['listID']]);
    }));
    $store['follows'] = array_values(array_filter($store['follows'], function ($pair) use ($personID) {
        return (int) $pair[0] !== $personID && (int) $pair[1] !== $personID;
    }));
    $store['users'] = array_values(array_filter($store['users'], function ($user) use ($personID) {
        return (int) $user['personID'] !== $personID;
    }));
    foreach (array_keys($affectedMovies) as $movieID) {
        app_recalculate_movie($store, (int) $movieID);
    }
}

function app_follow(array &$store, int $personID, int $targetID): void
{
    if ($personID === $targetID) {
        app_error(400, 'You cannot follow yourself');
    }
    if (app_find_user($store, $targetID) === null) {
        app_error(404, 'User not found');
    }
    foreach ($store['follows'] as $pair) {
        if ((int) $pair[0] === $personID && (int) $pair[1] === $targetID) {
            return;
        }
    }
    $store['follows'][] = [$personID, $targetID];
}

function app_unfollow(array &$store, int $personID, int $targetID): void
{
    $store['follows'] = array_values(array_filter($store['follows'], function ($pair) use ($personID, $targetID) {
        return (int) $pair[0] !== $personID || (int) $pair[1] !== $targetID;
    }));
}

function app_user_card(array $user, ?int $viewerID, array $store): array
{
    $isFollowing = false;
    if ($viewerID !== null) {
        foreach ($store['follows'] as $pair) {
            if ((int) $pair[0] === $viewerID && (int) $pair[1] === (int) $user['personID']) {
                $isFollowing = true;
                break;
            }
        }
    }
    return [
        'personID' => $user['personID'],
        'username' => $user['username'],
        'bio' => $user['bio'],
        'profilePictureURL' => $user['profilePictureURL'],
        'isMe' => $viewerID !== null && (int) $user['personID'] === $viewerID,
        'isFollowing' => $isFollowing,
    ];
}

function app_get_connections(array $store, int $personID, ?int $viewerID, bool $followers): array
{
    if (app_find_user($store, $personID) === null) {
        app_error(404, 'User not found');
    }
    $users = [];
    foreach ($store['follows'] as $pair) {
        $match = $followers
            ? (int) $pair[1] === $personID
            : (int) $pair[0] === $personID;
        if (!$match) {
            continue;
        }
        $relatedID = $followers ? (int) $pair[0] : (int) $pair[1];
        $user = app_find_user($store, $relatedID);
        if ($user !== null) {
            $users[] = app_user_card($user, $viewerID, $store);
        }
    }
    usort($users, function ($a, $b) {
        return strcasecmp($a['username'], $b['username']);
    });
    return $users;
}

function app_get_user_reviews(array $store, int $personID): array
{
    $reviews = array_values(array_filter($store['reviews'], function ($review) use ($personID) {
        return (int) $review['personID'] === $personID;
    }));
    usort($reviews, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });

    $result = [];
    foreach ($reviews as $review) {
        $movie = app_find_movie($store, (int) $review['movieID']);
        if ($movie === null) {
            continue;
        }
        $result[] = [
            'reviewID' => $review['reviewID'],
            'movieID' => $movie['movieID'],
            'title' => $movie['title'],
            'yearReleased' => $movie['yearReleased'],
            'genres' => $movie['genres'],
            'posterURL' => $movie['posterURL'],
            'rating' => $review['rating'],
            'comment' => $review['comment'],
            'date' => $review['date'],
        ];
    }
    return $result;
}

function app_movie_card(array $store, int $movieID): ?array
{
    $movie = app_find_movie($store, $movieID);
    if ($movie === null) {
        return null;
    }
    return [
        'movieID' => $movie['movieID'],
        'title' => $movie['title'],
        'yearReleased' => $movie['yearReleased'],
        'posterURL' => $movie['posterURL'],
    ];
}

function app_get_user_lists(array $store, int $personID): array
{
    $lists = [];
    foreach ($store['lists'] as $list) {
        if ((int) $list['personID'] !== $personID) {
            continue;
        }
        $movies = [];
        foreach ($store['listMovies'] as $item) {
            if ((int) $item['listID'] === (int) $list['listID']) {
                $card = app_movie_card($store, (int) $item['movieID']);
                if ($card !== null) {
                    $movies[] = $card;
                }
            }
        }
        $lists[] = [
            'listID' => $list['listID'],
            'listName' => $list['listName'],
            'isSystem' => in_array($list['listName'], ['Favorites', 'Watch Later'], true),
            'movies' => $movies,
        ];
    }
    $reviewed = array_map(function ($review) use ($store) {
        return app_movie_card($store, (int) $review['movieID']);
    }, app_get_user_reviews($store, $personID));
    $reviewed = array_values(array_filter($reviewed));
    return [
        'lists' => $lists,
        'recentlyWatched' => array_slice($reviewed, 0, 10),
        'reviewed' => $reviewed,
    ];
}

function app_clean_list_name($name): string
{
    if (!is_scalar($name) && $name !== null) {
        app_error(400, 'List name must be text');
    }
    $name = trim((string) ($name ?? ''));
    if ($name === '') {
        app_error(400, 'List name is required');
    }
    if (strlen($name) > 100) {
        app_error(400, 'List name is too long (max 100 characters)');
    }
    if (in_array(strtolower($name), ['recently watched', 'reviewed'], true)) {
        app_error(400, 'That name is reserved');
    }
    return $name;
}

function app_find_owned_list_index(array $store, int $listID, int $personID): int
{
    foreach ($store['lists'] as $index => $list) {
        if ((int) $list['listID'] === $listID && (int) $list['personID'] === $personID) {
            return $index;
        }
    }
    app_error(404, 'List not found');
}

function app_list_name_taken(array $store, int $personID, string $name, ?int $exceptID = null): bool
{
    foreach ($store['lists'] as $list) {
        if ((int) $list['personID'] === $personID
            && (int) $list['listID'] !== $exceptID
            && strtolower($list['listName']) === strtolower($name)) {
            return true;
        }
    }
    return false;
}

function app_create_list(array &$store, int $personID, $name): int
{
    $name = app_clean_list_name($name);
    if (app_list_name_taken($store, $personID, $name)) {
        app_error(409, 'You already have a list with that name');
    }
    $listID = $store['next']['listID']++;
    $store['lists'][] = ['listID' => $listID, 'personID' => $personID, 'listName' => $name];
    return $listID;
}

function app_get_list(array $store, int $listID, int $personID): array
{
    $index = app_find_owned_list_index($store, $listID, $personID);
    $list = $store['lists'][$index];
    $movies = [];
    foreach ($store['listMovies'] as $item) {
        if ((int) $item['listID'] === $listID) {
            $card = app_movie_card($store, (int) $item['movieID']);
            if ($card !== null) {
                $movies[] = $card;
            }
        }
    }
    return [
        'listID' => $list['listID'],
        'listName' => $list['listName'],
        'isSystem' => in_array($list['listName'], ['Favorites', 'Watch Later'], true),
        'movies' => $movies,
    ];
}

function app_rename_list(array &$store, int $listID, int $personID, $name): void
{
    $index = app_find_owned_list_index($store, $listID, $personID);
    $current = $store['lists'][$index]['listName'];
    if (in_array($current, ['Favorites', 'Watch Later'], true)) {
        app_error(400, '"' . $current . '" can\'t be renamed');
    }
    $name = app_clean_list_name($name);
    if (app_list_name_taken($store, $personID, $name, $listID)) {
        app_error(409, 'You already have a list with that name');
    }
    $store['lists'][$index]['listName'] = $name;
}

function app_delete_list(array &$store, int $listID, int $personID): void
{
    $index = app_find_owned_list_index($store, $listID, $personID);
    $list = $store['lists'][$index];
    if (in_array($list['listName'], ['Favorites', 'Watch Later'], true)) {
        app_error(400, '"' . $list['listName'] . '" can\'t be deleted');
    }
    $store['lists'] = array_values(array_filter($store['lists'], function ($item) use ($listID) {
        return (int) $item['listID'] !== $listID;
    }));
    $store['listMovies'] = array_values(array_filter($store['listMovies'], function ($item) use ($listID) {
        return (int) $item['listID'] !== $listID;
    }));
}

function app_remove_from_list(array &$store, int $listID, int $movieID, int $personID): void
{
    app_find_owned_list_index($store, $listID, $personID);
    $store['listMovies'] = array_values(array_filter($store['listMovies'], function ($item) use ($listID, $movieID) {
        return (int) $item['listID'] !== $listID || (int) $item['movieID'] !== $movieID;
    }));
}

function app_get_movie_lists(array $store, int $movieID, int $personID): array
{
    $result = [];
    foreach ($store['lists'] as $list) {
        if ((int) $list['personID'] !== $personID) {
            continue;
        }
        $hasMovie = false;
        foreach ($store['listMovies'] as $item) {
            if ((int) $item['listID'] === (int) $list['listID'] && (int) $item['movieID'] === $movieID) {
                $hasMovie = true;
                break;
            }
        }
        $result[] = [
            'listID' => $list['listID'],
            'listName' => $list['listName'],
            'hasMovie' => $hasMovie,
        ];
    }
    return $result;
}

function app_set_movie_lists(array &$store, int $movieID, int $personID, array $listIDs): void
{
    $wanted = [];
    foreach ($listIDs as $listID) {
        if (is_numeric($listID)) {
            $wanted[(int) $listID] = true;
        }
    }
    foreach ($store['lists'] as $list) {
        if ((int) $list['personID'] !== $personID) {
            continue;
        }
        $listID = (int) $list['listID'];
        $hasMovie = false;
        foreach ($store['listMovies'] as $item) {
            if ((int) $item['listID'] === $listID && (int) $item['movieID'] === $movieID) {
                $hasMovie = true;
                break;
            }
        }
        if (isset($wanted[$listID]) && !$hasMovie) {
            $store['listMovies'][] = ['listID' => $listID, 'movieID' => $movieID];
        } elseif (!isset($wanted[$listID]) && $hasMovie) {
            $store['listMovies'] = array_values(array_filter($store['listMovies'], function ($item) use ($listID, $movieID) {
                return (int) $item['listID'] !== $listID || (int) $item['movieID'] !== $movieID;
            }));
        }
    }
}

function app_get_movie_reviews(array $store, int $movieID): array
{
    $reviews = array_values(array_filter($store['reviews'], function ($review) use ($movieID) {
        return (int) $review['movieID'] === $movieID;
    }));
    usort($reviews, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    foreach ($reviews as &$review) {
        $user = app_find_user($store, (int) $review['personID']);
        $review['username'] = $user['username'] ?? 'unknown';
    }
    unset($review);
    return $reviews;
}

function app_add_or_update_review(array &$store, int $personID, int $movieID, float $rating, ?string $comment): void
{
    if (app_find_user($store, $personID) === null) {
        app_error(404, 'User not found');
    }
    if (app_find_movie($store, $movieID) === null) {
        app_error(404, 'Movie not found');
    }
    foreach ($store['reviews'] as &$review) {
        if ((int) $review['personID'] === $personID && (int) $review['movieID'] === $movieID) {
            $review['rating'] = $rating;
            $review['comment'] = $comment;
            $review['date'] = date('Y-m-d\TH:i:sP');
            unset($review);
            app_recalculate_movie($store, $movieID);
            return;
        }
    }
    unset($review);

    $store['reviews'][] = [
        'reviewID' => $store['next']['reviewID']++,
        'movieID' => $movieID,
        'personID' => $personID,
        'rating' => $rating,
        'comment' => $comment,
        'date' => date('Y-m-d\TH:i:sP'),
    ];
    app_recalculate_movie($store, $movieID);
}

function app_delete_review(array &$store, int $reviewID, int $personID): bool
{
    foreach ($store['reviews'] as $index => $review) {
        if ((int) $review['reviewID'] === $reviewID && (int) $review['personID'] === $personID) {
            $movieID = (int) $review['movieID'];
            array_splice($store['reviews'], $index, 1);
            app_recalculate_movie($store, $movieID);
            return true;
        }
    }
    return false;
}

function app_search_users(array $store, string $query, int $viewerID): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $result = [];
    foreach ($store['users'] as $user) {
        if ((int) $user['personID'] === $viewerID) {
            continue;
        }

        $name = trim(($user['firstName'] ?? '') . ' ' . ($user['lastName'] ?? ''));
        if (stripos((string) $user['username'], $query) === false
            && stripos($name, $query) === false) {
            continue;
        }

        $result[] = app_user_card($user, $viewerID, $store);
        
    }

    usort($result, fn($a, $b) => strcasecmp($a['username'], $b['username']));
    return array_slice($result, 0, 20);
}
