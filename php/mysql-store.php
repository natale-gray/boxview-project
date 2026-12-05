<?php

function app_storage_driver(): string
{
    $driver = strtolower(trim(getenv('BOXVIEW_STORAGE') ?: 'json'));
    if (!in_array($driver, ['json', 'mysql'], true)) {
        throw new RuntimeException('BOXVIEW_STORAGE must be either "json" or "mysql".');
    }
    return $driver;
}

function app_mysql_connection(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('BOXVIEW_DB_HOST') ?: 'mysql01.cs.virginia.edu';
    $database = getenv('BOXVIEW_DB_NAME') ?: '';
    $username = getenv('BOXVIEW_DB_USER') ?: '';
    $password = getenv('BOXVIEW_DB_PASSWORD');
    if ($database === '' || $username === '' || $password === false || $password === '') {
        throw new RuntimeException('Set BOXVIEW_DB_NAME, BOXVIEW_DB_USER, and BOXVIEW_DB_PASSWORD to use MySQL.');
    }
    if (!preg_match('/^[A-Za-z0-9.-]+$/', $host) || !preg_match('/^[A-Za-z0-9_]+$/', $database)) {
        throw new RuntimeException('The MySQL host or database name contains invalid characters.');
    }

    $dsn = 'mysql:host=' . $host . ';dbname=' . $database . ';charset=utf8mb4';
    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $connection;
}

function app_mysql_query(PDO $connection, string $sql, array $parameters = []): array
{
    $statement = $connection->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll();
}

function app_mysql_load_store(PDO $connection): array
{
    $movies = [];
    foreach (app_mysql_query($connection, '
        SELECT movieID, title, yearReleased, synopsis, posterURL, averageRating
        FROM Movie
    ') as $row) {
        $movieID = (int) $row['movieID'];
        $movies[$movieID] = [
            'movieID' => $movieID,
            'title' => (string) $row['title'],
            'yearReleased' => $row['yearReleased'] === null ? null : (int) $row['yearReleased'],
            'genres' => [],
            'directors' => [],
            'cast' => [],
            'averageRating' => $row['averageRating'] === null ? null : (float) $row['averageRating'],
            'synopsis' => $row['synopsis'],
            'posterURL' => $row['posterURL'],
        ];
    }

    foreach (app_mysql_query($connection, '
        SELECT hg.movieID, g.genreName
        FROM hasAGenre hg
        JOIN Genre g ON g.genreID = hg.genreID
    ') as $row) {
        $movieID = (int) $row['movieID'];
        if (isset($movies[$movieID])) {
            $movies[$movieID]['genres'][] = (string) $row['genreName'];
        }
    }

    foreach ([
        'directors' => '
            SELECT d.movieID, TRIM(CONCAT_WS(CHAR(32), p.firstName, p.lastName)) AS personName
            FROM Directs d
            JOIN Person p ON p.personID = d.personID
        ',
        'cast' => '
            SELECT a.movieID, TRIM(CONCAT_WS(CHAR(32), p.firstName, p.lastName)) AS personName
            FROM Acts a
            JOIN Person p ON p.personID = a.personID
        ',
    ] as $field => $sql) {
        foreach (app_mysql_query($connection, $sql) as $row) {
            $movieID = (int) $row['movieID'];
            if (isset($movies[$movieID])) {
                $movies[$movieID][$field][] = (string) $row['personName'];
            }
        }
    }

    $users = [];
    foreach (app_mysql_query($connection, '
        SELECT u.personID, u.googleID, u.username, u.email, u.bio, u.phoneNumber,
               u.birthday, u.profilePictureURL, p.firstName, p.lastName
        FROM `User` u
        JOIN Person p ON p.personID = u.personID
    ') as $row) {
        $users[] = [
            'personID' => (int) $row['personID'],
            'googleID' => $row['googleID'],
            'username' => (string) $row['username'],
            'firstName' => (string) $row['firstName'],
            'lastName' => (string) $row['lastName'],
            'bio' => (string) ($row['bio'] ?? ''),
            'email' => (string) $row['email'],
            'phoneNumber' => (string) ($row['phoneNumber'] ?? ''),
            'birthday' => $row['birthday'],
            'profilePictureURL' => $row['profilePictureURL'],
        ];
    }

    $reviews = [];
    foreach (app_mysql_query($connection, '
        SELECT reviewID, movieID, personID, rating, comment, `date` AS reviewDate
        FROM Review
    ') as $row) {
        $reviews[] = [
            'reviewID' => (int) $row['reviewID'],
            'movieID' => (int) $row['movieID'],
            'personID' => (int) $row['personID'],
            'rating' => (float) $row['rating'],
            'comment' => $row['comment'],
            'date' => str_replace(' ', 'T', (string) $row['reviewDate']),
        ];
    }

    $follows = [];
    foreach (app_mysql_query($connection, 'SELECT personID, followingID FROM Follows') as $row) {
        $follows[] = [(int) $row['personID'], (int) $row['followingID']];
    }

    $lists = [];
    foreach (app_mysql_query($connection, 'SELECT listID, personID, listName FROM MovieList') as $row) {
        $lists[] = [
            'listID' => (int) $row['listID'],
            'personID' => (int) $row['personID'],
            'listName' => (string) $row['listName'],
        ];
    }

    $listMovies = [];
    foreach (app_mysql_query($connection, 'SELECT listID, movieID FROM ListMovie') as $row) {
        $listMovies[] = [
            'listID' => (int) $row['listID'],
            'movieID' => (int) $row['movieID'],
        ];
    }

    $next = [];
    foreach (['reviewID' => 'Review', 'listID' => 'MovieList', 'personID' => 'Person'] as $key => $table) {
        $row = app_mysql_query(
            $connection,
            'SELECT COALESCE(MAX(' . $key . '), 0) + 1 AS nextID FROM `' . $table . '`'
        );
        $next[$key] = (int) $row[0]['nextID'];
    }

    return [
        'next' => $next,
        'movies' => array_values($movies),
        'users' => $users,
        'reviews' => $reviews,
        'follows' => $follows,
        'lists' => $lists,
        'listMovies' => $listMovies,
    ];
}

function app_mysql_index_rows(array $rows, string $key): array
{
    $indexed = [];
    foreach ($rows as $row) {
        $indexed[(string) $row[$key]] = $row;
    }
    return $indexed;
}

function app_mysql_datetime($value): string
{
    try {
        return (new DateTimeImmutable((string) $value))->format('Y-m-d H:i:s');
    } catch (Throwable $error) {
        throw new RuntimeException('A review has an invalid date.', 0, $error);
    }
}

function app_mysql_execute(PDO $connection, string $sql, array $parameters): void
{
    $statement = $connection->prepare($sql);
    $statement->execute($parameters);
}

function app_mysql_save_store(PDO $connection, array $before, array $after): void
{
    $beforeLists = app_mysql_index_rows($before['lists'], 'listID');
    $afterLists = app_mysql_index_rows($after['lists'], 'listID');
    $beforeReviews = app_mysql_index_rows($before['reviews'], 'reviewID');
    $afterReviews = app_mysql_index_rows($after['reviews'], 'reviewID');
    $beforeUsers = app_mysql_index_rows($before['users'], 'personID');
    $afterUsers = app_mysql_index_rows($after['users'], 'personID');

    $beforeListMovies = [];
    foreach ($before['listMovies'] as $item) {
        $beforeListMovies[$item['listID'] . ':' . $item['movieID']] = $item;
    }
    $afterListMovies = [];
    foreach ($after['listMovies'] as $item) {
        $afterListMovies[$item['listID'] . ':' . $item['movieID']] = $item;
    }

    foreach ($beforeListMovies as $key => $item) {
        if (!isset($afterListMovies[$key])) {
            $list = $beforeLists[(string) $item['listID']] ?? null;
            if ($list !== null) {
                app_mysql_execute($connection, '
                    DELETE FROM ListMovie WHERE listID = ? AND personID = ? AND movieID = ?
                ', [$item['listID'], $list['personID'], $item['movieID']]);
            }
        }
    }

    foreach ($beforeReviews as $reviewID => $review) {
        if (!isset($afterReviews[$reviewID])) {
            app_mysql_execute($connection, 'DELETE FROM Review WHERE reviewID = ?', [$reviewID]);
        }
    }

    $beforeFollows = [];
    foreach ($before['follows'] as $pair) {
        $beforeFollows[$pair[0] . ':' . $pair[1]] = $pair;
    }
    $afterFollows = [];
    foreach ($after['follows'] as $pair) {
        $afterFollows[$pair[0] . ':' . $pair[1]] = $pair;
    }
    foreach ($beforeFollows as $key => $pair) {
        if (!isset($afterFollows[$key])) {
            app_mysql_execute($connection, '
                DELETE FROM Follows WHERE personID = ? AND followingID = ?
            ', $pair);
        }
    }

    foreach ($beforeLists as $listID => $list) {
        if (!isset($afterLists[$listID])) {
            app_mysql_execute($connection, 'DELETE FROM ListMovie WHERE listID = ?', [$listID]);
            app_mysql_execute($connection, '
                DELETE FROM MovieList WHERE listID = ? AND personID = ?
            ', [$listID, $list['personID']]);
        }
    }

    foreach ($beforeUsers as $personID => $user) {
        if (!isset($afterUsers[$personID])) {
            app_mysql_execute($connection, 'DELETE FROM `User` WHERE personID = ?', [$personID]);
            app_mysql_execute($connection, '
                DELETE FROM Person
                WHERE personID = ?
                  AND NOT EXISTS (SELECT 1 FROM Acts WHERE personID = ?)
                  AND NOT EXISTS (SELECT 1 FROM Directs WHERE personID = ?)
                  AND NOT EXISTS (SELECT 1 FROM CastMember WHERE personID = ?)
                  AND NOT EXISTS (SELECT 1 FROM Director WHERE personID = ?)
            ', [$personID, $personID, $personID, $personID, $personID]);
        }
    }

    foreach ($afterUsers as $personID => $user) {
        $previous = $beforeUsers[$personID] ?? null;
        if ($previous === null) {
            app_mysql_execute($connection, '
                INSERT INTO Person (personID, firstName, lastName, gender, age)
                VALUES (?, ?, ?, NULL, NULL)
            ', [$personID, $user['firstName'], $user['lastName']]);
            app_mysql_execute($connection, '
                INSERT INTO `User`
                    (personID, googleID, username, email, bio, phoneNumber, birthday, profilePictureURL)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ', [
                $personID,
                $user['googleID'] ?? null,
                $user['username'],
                $user['email'],
                $user['bio'],
                $user['phoneNumber'],
                $user['birthday'],
                $user['profilePictureURL'],
            ]);
        } elseif ($previous != $user) {
            app_mysql_execute($connection, '
                UPDATE Person SET firstName = ?, lastName = ? WHERE personID = ?
            ', [$user['firstName'], $user['lastName'], $personID]);
            app_mysql_execute($connection, '
                UPDATE `User`
                SET googleID = ?, username = ?, email = ?, bio = ?, phoneNumber = ?,
                    birthday = ?, profilePictureURL = ?
                WHERE personID = ?
            ', [
                $user['googleID'] ?? null,
                $user['username'],
                $user['email'],
                $user['bio'],
                $user['phoneNumber'],
                $user['birthday'],
                $user['profilePictureURL'],
                $personID,
            ]);
        }
    }

    foreach ($afterReviews as $reviewID => $review) {
        $parameters = [
            $review['movieID'],
            $review['personID'],
            $review['comment'],
            $review['rating'],
            app_mysql_datetime($review['date']),
        ];
        if (!isset($beforeReviews[$reviewID])) {
            app_mysql_execute($connection, '
                INSERT INTO Review (reviewID, movieID, personID, comment, rating, `date`)
                VALUES (?, ?, ?, ?, ?, ?)
            ', array_merge([$reviewID], $parameters));
        } elseif ($beforeReviews[$reviewID] != $review) {
            app_mysql_execute($connection, '
                UPDATE Review
                SET movieID = ?, personID = ?, comment = ?, rating = ?, `date` = ?
                WHERE reviewID = ?
            ', array_merge($parameters, [$reviewID]));
        }
    }

    foreach ($afterLists as $listID => $list) {
        if (!isset($beforeLists[$listID])) {
            app_mysql_execute($connection, '
                INSERT INTO MovieList (listID, personID, listName) VALUES (?, ?, ?)
            ', [$listID, $list['personID'], $list['listName']]);
        } elseif ($beforeLists[$listID] != $list) {
            app_mysql_execute($connection, '
                UPDATE MovieList SET listName = ? WHERE listID = ? AND personID = ?
            ', [$list['listName'], $listID, $list['personID']]);
        }
    }

    foreach ($afterFollows as $key => $pair) {
        if (!isset($beforeFollows[$key])) {
            app_mysql_execute($connection, '
                INSERT INTO Follows (personID, followingID) VALUES (?, ?)
            ', $pair);
        }
    }

    foreach ($afterListMovies as $key => $item) {
        if (!isset($beforeListMovies[$key])) {
            $list = $afterLists[(string) $item['listID']] ?? null;
            if ($list === null) {
                throw new RuntimeException('A movie list entry refers to a missing list.');
            }
            app_mysql_execute($connection, '
                INSERT INTO ListMovie (listID, personID, movieID) VALUES (?, ?, ?)
            ', [$item['listID'], $list['personID'], $item['movieID']]);
        }
    }

    $beforeMovies = app_mysql_index_rows($before['movies'], 'movieID');
    foreach ($after['movies'] as $movie) {
        $movieID = (string) $movie['movieID'];
        if (isset($beforeMovies[$movieID])
            && $beforeMovies[$movieID]['averageRating'] != $movie['averageRating']) {
            app_mysql_execute($connection, '
                UPDATE Movie SET averageRating = ? WHERE movieID = ?
            ', [$movie['averageRating'], $movie['movieID']]);
        }
    }
}

function app_mysql_store_read(callable $callback)
{
    $connection = app_mysql_connection();
    $connection->beginTransaction();
    try {
        $store = app_mysql_load_store($connection);
        $result = $callback($store);
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function app_mysql_store_write(callable $callback)
{
    $connection = app_mysql_connection();
    $connection->beginTransaction();
    try {
        $store = app_mysql_load_store($connection);
        $before = $store;
        $result = $callback($store);
        app_mysql_save_store($connection, $before, $store);
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}
