<?php
require_once __DIR__ . '/creators.php';

const SLOWSUNDAY_FINDER_API = 'https://www.googleapis.com/youtube/v3/';
const SLOWSUNDAY_FINDER_MIN_SUBS = 1000;
const SLOWSUNDAY_FINDER_MAX_SUBS = 50000;
// Trailers and Shorts are shorter than this; the let's plays and reviews worth a free copy are longer.
const SLOWSUNDAY_FINDER_MIN_SECONDS = 240;
// A channel still posting has at least this many uploads in the last SLOWSUNDAY_FINDER_ACTIVE_DAYS days.
const SLOWSUNDAY_FINDER_ACTIVE_UPLOADS = 3;
const SLOWSUNDAY_FINDER_ACTIVE_DAYS = 60;

const SLOWSUNDAY_FINDER_QUERIES = [
    'farmus' => ['cozy farming game', 'new cozy games', 'farming sim indie', 'relaxing farm game'],
    'fishus' => ['cozy fishing game', 'fishing game indie', 'relaxing fishing game', 'new cozy games'],
    'mosaicus' => ['cozy puzzle game', 'relaxing puzzle game indie', 'cozy crafting game', 'new cozy games'],
    'legionus' => ['megabonk', 'bullet heaven game', 'vampire survivors like', 'survivors like roguelite'],
];

// The games are Roman, so Roman history and classics channels are asked too, and the drafts pitch them the real history in the game.
const SLOWSUNDAY_FINDER_HISTORY_QUERIES = [
    'farmus' => ['ancient Roman farming', 'Roman daily life'],
    'fishus' => ['ancient Roman food', 'Roman fishing history'],
    'mosaicus' => ['Roman mosaics', 'Pompeii art'],
    'legionus' => ['Roman legion history', 'Roman army'],
];

// Farmus and Fishus keep playing in a strip at the bottom of the screen, so streamers who keep their screen on camera for hours are asked too.
const SLOWSUNDAY_FINDER_STUDY_QUERIES = ['study with me', 'work with me live', 'study with me lofi', 'pomodoro study with me'];

/** @return array{0:int, 1:string} */
function slowsunday_finder_http(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, $body === false ? '' : (string) $body];
}

/**
 * Calls the YouTube Data API.
 *
 * @return array{ok:true, data:array}|array{ok:false, error:string}
 */
function slowsunday_finder_get(string $path, array $params, callable $http): array
{
    $key = (string) ($_ENV['YOUTUBE_API_KEY'] ?? '');
    [$status, $body] = $http(SLOWSUNDAY_FINDER_API . $path . '?' . http_build_query($params + ['key' => $key]));
    $data = json_decode($body, true);
    $data = is_array($data) ? $data : [];
    if ($status === 200) {
        return ['ok' => true, 'data' => $data];
    }
    $reason = (string) ($data['error']['errors'][0]['reason'] ?? '');
    error_log('slowsunday finder ' . $path . ': HTTP ' . $status . ' ' . $reason);
    return ['ok' => false, 'error' => match (true) {
        in_array($reason, ['quotaExceeded', 'rateLimitExceeded', 'dailyLimitExceeded'], true) => 'quota',
        $status === 400 || $status === 403 => 'refused',
        default => 'failed',
    }];
}

function slowsunday_finder_text(mixed $text): string
{
    return trim(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** The first address in the texts that is not an obvious non-contact. */
function slowsunday_finder_email(string ...$texts): ?string
{
    foreach ($texts as $text) {
        if (preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', $text, $matches) < 1) {
            continue;
        }
        foreach ($matches[0] as $address) {
            $address = rtrim($address, '.');
            if (preg_match('/^(no-?reply|do-?not-?reply)@|@example\.(com|org)$/i', $address) !== 1) {
                return $address;
            }
        }
    }
    return null;
}

/** Whether a channel's name or description shows it makes games rather than plays them. */
function slowsunday_finder_is_studio(string $title, string $description): bool
{
    if (preg_match('/\b(studios?|interactive|entertainment|publishing|games? ?dev)\b/i', $title) === 1) {
        return true;
    }
    return preg_match(
        '/\b(game|games|indie|independent|development) studio\b|\bwe (make|develop|create|build) (\w+ ){0,2}games\b'
        . '|\bwe(\'re| are) an? (\w+ ){0,3}(studio|developer|publisher)\b|\bour (new |upcoming |latest |first |debut |next )?games?\b'
        . '|\bwishlist|\bdevlogs?\b|\bdevelopers? of\b/i',
        $description
    ) === 1;
}

/** Whether a video is a studio's own upload or too short to be a let's play or review; an unknown length passes. */
function slowsunday_finder_is_promo(string $title, ?int $seconds): bool
{
    return preg_match('/\b(trailer|teaser|devlogs?|wishlist|announce(ment)?)\b/i', $title) === 1
        || ($seconds !== null && $seconds < SLOWSUNDAY_FINDER_MIN_SECONDS);
}

/** A video's length in seconds from YouTube's ISO 8601 duration, or null when it has none. */
function slowsunday_finder_seconds(mixed $duration): ?int
{
    if (!is_string($duration) || preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $duration, $m) !== 1 || $duration === 'P0D') {
        return null;
    }
    return (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60 + (int) ($m[4] ?? 0);
}

/**
 * Whether a channel has posted at least SLOWSUNDAY_FINDER_ACTIVE_UPLOADS videos in the last SLOWSUNDAY_FINDER_ACTIVE_DAYS days.
 *
 * @return array{ok:true, active:bool}|array{ok:false, error:string}
 */
function slowsunday_finder_is_active(string $channelId, array $channel, callable $http, int $now): array
{
    $uploads = (string) ($channel['contentDetails']['relatedPlaylists']['uploads'] ?? ('UU' . substr($channelId, 2)));
    $res = slowsunday_finder_get('playlistItems', ['part' => 'contentDetails', 'playlistId' => $uploads], $http);
    if (!$res['ok']) {
        // A channel with no uploads has no playlist, so only a spent quota stops the search.
        return $res['error'] === 'quota' ? $res : ['ok' => true, 'active' => false];
    }
    $since = $now - SLOWSUNDAY_FINDER_ACTIVE_DAYS * 86400;
    $recent = 0;
    foreach ($res['data']['items'] ?? [] as $item) {
        $at = strtotime((string) ($item['contentDetails']['videoPublishedAt'] ?? ''));
        if ($at !== false && $at >= $since) {
            $recent++;
        }
    }
    return ['ok' => true, 'active' => $recent >= SLOWSUNDAY_FINDER_ACTIVE_UPLOADS];
}

/**
 * Hides the game's waiting studios for good and drops its waiting trailers, Shorts and quiet channels, which a later Find can bring back.
 *
 * @return array{ok:true, cleared:int}|array{ok:false, error:string}
 */
function slowsunday_finder_clear(PDO $pdo, string $game, callable $http, int $now): array
{
    $env = current_environment();
    $stmt = $pdo->prepare("SELECT id, channel_id, title, video_id, video_title FROM slowsunday_creator_candidates WHERE environment = ? AND game = ? AND status = 'new'");
    $stmt->execute([$env, $game]);
    $rows = $stmt->fetchAll();
    $channels = [];
    $seconds = [];
    foreach (array_chunk($rows, 50) as $chunk) {
        $res = slowsunday_finder_get('channels', ['part' => 'snippet,contentDetails', 'id' => implode(',', array_column($chunk, 'channel_id'))], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $channel) {
            $channels[(string) ($channel['id'] ?? '')] = $channel;
        }
        $res = slowsunday_finder_get('videos', ['part' => 'contentDetails', 'id' => implode(',', array_column($chunk, 'video_id'))], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $video) {
            $seconds[(string) ($video['id'] ?? '')] = slowsunday_finder_seconds($video['contentDetails']['duration'] ?? null);
        }
    }
    $hide = $pdo->prepare("UPDATE slowsunday_creator_candidates SET status = 'hidden' WHERE id = ? AND environment = ? AND status = 'new'");
    $drop = $pdo->prepare("DELETE FROM slowsunday_creator_candidates WHERE id = ? AND environment = ? AND status = 'new'");
    $cleared = 0;
    foreach ($rows as $row) {
        $channel = $channels[$row['channel_id']] ?? [];
        if (slowsunday_finder_is_studio((string) $row['title'], (string) ($channel['snippet']['description'] ?? ''))) {
            $hide->execute([$row['id'], $env]);
            $cleared += $hide->rowCount();
            continue;
        }
        $drops = slowsunday_finder_is_promo((string) $row['video_title'], $seconds[$row['video_id']] ?? null);
        if (!$drops) {
            $active = slowsunday_finder_is_active((string) $row['channel_id'], $channel, $http, $now);
            if (!$active['ok']) {
                return $active;
            }
            $drops = !$active['active'];
        }
        if ($drops) {
            $drop->execute([$row['id'], $env]);
            $cleared += $drop->rowCount();
        }
    }
    return ['ok' => true, 'cleared' => $cleared];
}

/**
 * Searches YouTube for channels that fit the game and stores the new ones: gaming and history channels, or study streamers when $audience is study.
 *
 * @param (callable(string):array{0:int,1:string})|null $http
 * @return array{ok:true, found:int, skipped:int, cleared:int}|array{ok:false, error:string}
 */
function slowsunday_find_creators(PDO $pdo, string $game, ?callable $http = null, ?int $now = null, string $audience = 'games'): array
{
    $queries = SLOWSUNDAY_FINDER_QUERIES[$game] ?? null;
    if ($queries === null || slowsunday_game($game) === null) {
        return ['ok' => false, 'error' => 'unknown_game'];
    }
    $study = $audience === 'study';
    if ($study && !in_array($game, SLOWSUNDAY_CREATOR_AUDIENCES['study']['games'], true)) {
        return ['ok' => false, 'error' => 'game_not_for_audience'];
    }
    if ((string) ($_ENV['YOUTUBE_API_KEY'] ?? '') === '') {
        return ['ok' => false, 'error' => 'no_key'];
    }
    $http ??= 'slowsunday_finder_http';
    // YouTube's policies limit how long unrefreshed API data may be kept.
    $pdo->prepare("DELETE FROM slowsunday_creator_candidates WHERE environment = ? AND status = 'new' AND found_at < NOW() - INTERVAL 30 DAY")
        ->execute([current_environment()]);
    $after = gmdate('Y-m-d\TH:i:s\Z', ($now ?? time()) - 30 * 86400);
    $env = current_environment();
    $cleared = slowsunday_finder_clear($pdo, $game, $http, $now ?? time());
    if (!$cleared['ok']) {
        return $cleared;
    }

    // The first (most relevant) video found for each channel is the one shown, and the search that found it says what kind of channel it is.
    $videos = [];
    $searches = $study ? array_map(fn (string $q) => [$q, 'study'], SLOWSUNDAY_FINDER_STUDY_QUERIES) : array_merge(
        array_map(fn (string $q) => [$q, 'games'], $queries),
        array_map(fn (string $q) => [$q, 'history'], SLOWSUNDAY_FINDER_HISTORY_QUERIES[$game] ?? [])
    );
    foreach ($searches as [$query, $audience]) {
        $res = slowsunday_finder_get('search', [
            'part' => 'snippet', 'type' => 'video', 'q' => $query, 'publishedAfter' => $after,
            'maxResults' => 50, 'relevanceLanguage' => 'en', 'order' => 'relevance',
        ], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $item) {
            $channelId = (string) ($item['snippet']['channelId'] ?? '');
            $videoId = (string) ($item['id']['videoId'] ?? '');
            if ($channelId !== '' && $videoId !== '' && !isset($videos[$channelId])) {
                $videos[$channelId] = [
                    'video_id' => $videoId,
                    'video_title' => slowsunday_finder_text($item['snippet']['title'] ?? ''),
                    'published' => (string) ($item['snippet']['publishedAt'] ?? ''),
                    'audience' => $audience,
                ];
            }
        }
    }

    $known = $pdo->prepare('SELECT channel_id FROM slowsunday_creator_candidates WHERE environment = ?');
    $known->execute([$env]);
    $known = array_flip($known->fetchAll(PDO::FETCH_COLUMN));
    $urls = $pdo->prepare('SELECT channel_url FROM slowsunday_creators WHERE environment = ? AND channel_url IS NOT NULL');
    $urls->execute([$env]);
    $urls = array_map('strtolower', $urls->fetchAll(PDO::FETCH_COLUMN));

    $fresh = array_values(array_diff(array_keys($videos), array_keys($known)));
    $skipped = count($videos) - count($fresh);

    $kept = [];
    foreach (array_chunk($fresh, 50) as $ids) {
        $res = slowsunday_finder_get('channels', ['part' => 'snippet,statistics,contentDetails', 'id' => implode(',', $ids)], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $channel) {
            $id = (string) ($channel['id'] ?? '');
            $stats = $channel['statistics'] ?? [];
            $subs = (int) ($stats['subscriberCount'] ?? 0);
            $handle = ltrim((string) ($channel['snippet']['customUrl'] ?? ''), '@');
            if ($id === '' || !in_array($id, $fresh, true) || !empty($stats['hiddenSubscriberCount'])
                || $subs < SLOWSUNDAY_FINDER_MIN_SUBS || $subs > SLOWSUNDAY_FINDER_MAX_SUBS) {
                continue;
            }
            $onList = false;
            foreach ($urls as $url) {
                if (str_contains($url, strtolower($id)) || ($handle !== '' && str_contains($url, '@' . strtolower($handle)))) {
                    $onList = true;
                    break;
                }
            }
            if ($onList || slowsunday_finder_is_studio((string) ($channel['snippet']['title'] ?? ''), (string) ($channel['snippet']['description'] ?? ''))) {
                continue;
            }
            $kept[$id] = [
                'title' => slowsunday_finder_text($channel['snippet']['title'] ?? ''),
                'handle' => $handle,
                'subscribers' => $subs,
                'description' => (string) ($channel['snippet']['description'] ?? ''),
                'raw' => $channel,
            ];
        }
    }
    $skipped += count($fresh) - count($kept);

    $descriptions = [];
    $durations = [];
    foreach (array_chunk(array_column(array_intersect_key($videos, $kept), 'video_id'), 50) as $ids) {
        $res = slowsunday_finder_get('videos', ['part' => 'snippet,contentDetails', 'id' => implode(',', $ids)], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $video) {
            $videoId = (string) ($video['id'] ?? '');
            $descriptions[$videoId] = (string) ($video['snippet']['description'] ?? '');
            $durations[$videoId] = slowsunday_finder_seconds($video['contentDetails']['duration'] ?? null);
        }
    }
    foreach ($kept as $id => $channel) {
        $keep = !slowsunday_finder_is_promo($videos[$id]['video_title'], $durations[$videos[$id]['video_id']] ?? null);
        if ($keep) {
            $active = slowsunday_finder_is_active($id, $channel['raw'], $http, $now ?? time());
            if (!$active['ok']) {
                return $active;
            }
            $keep = $active['active'];
        }
        if (!$keep) {
            unset($kept[$id]);
            $skipped++;
        }
    }

    $insert = $pdo->prepare(
        'INSERT INTO slowsunday_creator_candidates
         (environment, channel_id, title, handle, subscribers, game, audience, video_id, video_title, video_published_at, email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE channel_id = channel_id'
    );
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    $found = 0;
    try {
        foreach ($kept as $id => $channel) {
            $video = $videos[$id];
            $published = strtotime($video['published']);
            $insert->execute([
                $env, $id, mb_substr($channel['title'], 0, 255), $channel['handle'] !== '' ? mb_substr($channel['handle'], 0, 100) : null,
                $channel['subscribers'], $game, $video['audience'], $video['video_id'], mb_substr($video['video_title'], 0, 255),
                $published === false ? null : gmdate('Y-m-d H:i:s', $published),
                slowsunday_finder_email($channel['description'], $descriptions[$video['video_id']] ?? ''),
            ]);
            // A concurrent Find may have stored this channel first, which leaves zero rows changed.
            if ($insert->rowCount() === 1) {
                $found++;
            }
        }
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return ['ok' => true, 'found' => $found, 'skipped' => $skipped + count($kept) - $found, 'cleared' => $cleared['cleared']];
}

/**
 * How to ask YouTube for the creator's channel, and the video the search found them by, or null when nothing names a channel.
 *
 * @return array{params:array<string, string>, found_video:?string}|null
 */
function slowsunday_channel_lookup(PDO $pdo, array $creator): ?array
{
    $stmt = $pdo->prepare('SELECT channel_id, video_title FROM slowsunday_creator_candidates WHERE creator_id = ? AND environment = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([(int) $creator['id'], current_environment()]);
    if ($candidate = $stmt->fetch()) {
        return ['params' => ['id' => $candidate['channel_id']], 'found_video' => $candidate['video_title']];
    }
    $url = (string) ($creator['channel_url'] ?? '');
    if (preg_match('#youtube\.com/@([^/?\#\s]+)#i', $url, $m)) {
        return ['params' => ['forHandle' => rawurldecode($m[1])], 'found_video' => null];
    }
    if (preg_match('#youtube\.com/channel/([A-Za-z0-9_-]+)#i', $url, $m)) {
        return ['params' => ['id' => $m[1]], 'found_video' => null];
    }
    return null;
}

/**
 * Whether the creator streams on Twitch, going by a Twitch link in their note or in their YouTube channel's description; false when YouTube cannot be asked.
 */
function slowsunday_creator_on_twitch(PDO $pdo, array $creator, callable $http): bool
{
    if (slowsunday_links_twitch((string) ($creator['note'] ?? ''))) {
        return true;
    }
    $lookup = slowsunday_channel_lookup($pdo, $creator);
    if ($lookup === null || (string) ($_ENV['YOUTUBE_API_KEY'] ?? '') === '') {
        return false;
    }
    $res = slowsunday_finder_get('channels', ['part' => 'snippet'] + $lookup['params'], $http);
    return $res['ok'] && slowsunday_links_twitch((string) ($res['data']['items'][0]['snippet']['description'] ?? ''));
}

/** @return array<int, array> */
function slowsunday_creator_candidates(PDO $pdo, ?string $game = null): array
{
    $sql = "SELECT * FROM slowsunday_creator_candidates WHERE environment = ? AND status = 'new'";
    $params = [current_environment()];
    if ($game !== null) {
        $sql .= ' AND game = ?';
        $params[] = $game;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY found_at DESC, id DESC');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** @return array<string, int> the number of found channels still waiting, by game */
function slowsunday_candidate_counts(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT game, COUNT(*) FROM slowsunday_creator_candidates WHERE environment = ? AND status = 'new' GROUP BY game");
    $stmt->execute([current_environment()]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
}

function slowsunday_hide_candidate(PDO $pdo, int $id): bool
{
    $stmt = $pdo->prepare("UPDATE slowsunday_creator_candidates SET status = 'hidden' WHERE id = ? AND environment = ? AND status = 'new'");
    $stmt->execute([$id, current_environment()]);
    return $stmt->rowCount() === 1;
}

/**
 * @return array{ok:true, id:int, no_email?:bool}|array{ok:false, error:string, no_email?:bool}
 */
function slowsunday_add_candidate(PDO $pdo, int $id, string $email = ''): array
{
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_creator_candidates WHERE id = ? AND environment = ? AND status = 'new'");
    $stmt->execute([$id, current_environment()]);
    $candidate = $stmt->fetch();
    if (!$candidate) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $email = trim($email) !== '' ? trim($email) : (string) $candidate['email'];
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        $result = slowsunday_add_creator($pdo, [
            'name' => $candidate['title'],
            'email' => $email,
            'channel_url' => $candidate['handle'] !== null && $candidate['handle'] !== ''
                ? 'https://www.youtube.com/@' . $candidate['handle']
                : 'https://www.youtube.com/channel/' . $candidate['channel_id'],
            'game' => $candidate['game'],
            'audience' => $candidate['audience'],
            'note' => 'Found by search: ' . $candidate['video_title'],
        ]);
        if ($result['ok']) {
            $pdo->prepare("UPDATE slowsunday_creator_candidates SET status = 'added', creator_id = ? WHERE id = ? AND environment = ?")
                ->execute([$result['id'], $id, current_environment()]);
        }
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    if ($email === '') {
        $result['no_email'] = true;
    }
    return $result;
}
