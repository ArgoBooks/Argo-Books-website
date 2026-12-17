<?php
require_once __DIR__ . '/creators.php';

const SLOWSUNDAY_FINDER_API = 'https://www.googleapis.com/youtube/v3/';
const SLOWSUNDAY_FINDER_MIN_SUBS = 1000;
const SLOWSUNDAY_FINDER_MAX_SUBS = 50000;

const SLOWSUNDAY_FINDER_QUERIES = [
    'farmus' => ['cozy farming game', 'new cozy games', 'farming sim indie', 'relaxing farm game'],
    'fishus' => ['cozy fishing game', 'fishing game indie', 'relaxing fishing game', 'new cozy games'],
    'mosaicus' => ['cozy puzzle game', 'relaxing puzzle game indie', 'cozy crafting game', 'new cozy games'],
    'legionus' => ['survivors like game', 'bullet heaven game', 'vampire survivors like', 'roguelite indie game'],
];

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

/**
 * Searches YouTube for channels that fit the game and stores the new ones.
 *
 * @param (callable(string):array{0:int,1:string})|null $http
 * @return array{ok:true, found:int, skipped:int}|array{ok:false, error:string}
 */
function slowsunday_find_creators(PDO $pdo, string $game, ?callable $http = null, ?int $now = null): array
{
    $queries = SLOWSUNDAY_FINDER_QUERIES[$game] ?? null;
    if ($queries === null || slowsunday_game($game) === null) {
        return ['ok' => false, 'error' => 'unknown_game'];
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

    // The first (most relevant) video found for each channel is the one shown.
    $videos = [];
    foreach ($queries as $query) {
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
        $res = slowsunday_finder_get('channels', ['part' => 'snippet,statistics', 'id' => implode(',', $ids)], $http);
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
            if ($onList) {
                continue;
            }
            $kept[$id] = [
                'title' => slowsunday_finder_text($channel['snippet']['title'] ?? ''),
                'handle' => $handle,
                'subscribers' => $subs,
                'description' => (string) ($channel['snippet']['description'] ?? ''),
            ];
        }
    }
    $skipped += count($fresh) - count($kept);

    $descriptions = [];
    foreach (array_chunk(array_column(array_intersect_key($videos, $kept), 'video_id'), 50) as $ids) {
        $res = slowsunday_finder_get('videos', ['part' => 'snippet', 'id' => implode(',', $ids)], $http);
        if (!$res['ok']) {
            return $res;
        }
        foreach ($res['data']['items'] ?? [] as $video) {
            $descriptions[(string) ($video['id'] ?? '')] = (string) ($video['snippet']['description'] ?? '');
        }
    }

    $insert = $pdo->prepare(
        'INSERT INTO slowsunday_creator_candidates
         (environment, channel_id, title, handle, subscribers, game, video_id, video_title, video_published_at, email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
                $channel['subscribers'], $game, $video['video_id'], mb_substr($video['video_title'], 0, 255),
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
    return ['ok' => true, 'found' => $found, 'skipped' => $skipped + count($kept) - $found];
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
