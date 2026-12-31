<?php
// The first email to a creator, written ahead of time so it never states anything untrue about the game or how to get it.

// Who a creator is, by audience, with the label the admin shows and the games their emails can pitch.
const SLOWSUNDAY_CREATOR_AUDIENCES = [
    'games' => ['label' => 'Games', 'games' => ['farmus', 'fishus', 'mosaicus', 'legionus']],
    'history' => ['label' => 'History', 'games' => ['farmus', 'fishus', 'mosaicus', 'legionus']],
    'study' => ['label' => 'Study stream', 'games' => ['farmus', 'fishus']],
    'productivity' => ['label' => 'Productivity', 'games' => ['farmus', 'fishus']],
    'classroom' => ['label' => 'Classroom', 'games' => ['mosaicus', 'legionus']],
];

// What each game that shrinks into a strip at the bottom of the screen does there, finishing the sentence "{game} is ..." for streamers and writers.
const SLOWSUNDAY_CREATOR_COMPANIONS = [
    'farmus' => 'a cozy farming game on a Roman country estate that can shrink to a small strip along the bottom of the screen, where the farm keeps growing on its own while you work',
    'fishus' => 'a cozy fishing game on the Bay of Naples in AD 72 that can shrink to a small strip along the bottom of the screen and keep playing on its own while you work',
];

// What each game is, finishing the sentence "{game}, ..." in the email to a gaming channel.
const SLOWSUNDAY_CREATOR_PITCHES = [
    'farmus' => 'a cozy, semi-idle farming game on a Roman country estate, where you restore a ruined farmhouse into a grand villa and the farm keeps growing whether you play a little or a lot',
    'fishus' => 'a cozy fishing game on the Bay of Naples in AD 72, where you watch the fish swim under your boat, keep the finest in your own pond and make garum from the rest',
    'mosaicus' => 'a cozy craft and business game in a harbour town on the Bay of Naples, where you design Roman mosaic floors for the townsfolk and lay them stone by stone',
    'legionus' => 'a survivors-style action game in pixel art, where you march a Roman legion across eight provinces and a handful of soldiers grows into a hundred men holding off a screen full of barbarians',
];

// The real history each game shows and a video idea built on it, taken from the games' own store pages, for Roman history channels.
const SLOWSUNDAY_CREATOR_HISTORY = [
    'farmus' => [
        'history' => 'It is set on a Roman country estate in the hills: you restore a ruined farmhouse into a villa with a portico, a peristyle garden and a bathhouse wing, '
            . 'press olive oil and wine, keep bees, sell at the market around Floralia, Vinalia, Cerealia and Saturnalia, and make offerings at the household shrine to the Lares.',
        'idea' => 'a video on how a Roman country estate worked, with the game showing the villa, the presses and the festivals as you talk',
    ],
    'fishus' => [
        'history' => 'It is set on the Bay of Naples in AD 72, with Vesuvius green and quiet behind the harbour, and has sixty kinds of fish the Romans knew, caught at real places '
            . 'like the oyster beds of the Lucrine Lake and the sea caves of Capri. You keep fish in a pond cut into the rock, can give a moray earrings as the emperor\'s grandmother '
            . 'did for hers, and restore a garum works.',
        'idea' => 'a video on the Roman passion for fish, from moray ponds to garum, with the game showing each part as you talk',
    ],
    'mosaicus' => [
        'history' => 'It is set in a harbour town on the Bay of Naples in AD 72 and follows the real history of Roman mosaic: black and white geometry, then coloured marble and terracotta, '
            . 'then detailed picture panels, and finally glass and gold. Clients ask for real Roman fashions, like a guard dog with "Cave Canem" by the door, '
            . 'or a floor that looks like scraps from a feast were dropped on it.',
        'idea' => 'a video on how Roman mosaic changed over time, with the game showing each style as you talk',
    ],
    'legionus' => [
        'history' => 'Your legion marches across eight provinces on a map that follows the empire\'s real geography, against real leaders such as Arminius, Vercingetorix and Boudica. '
            . 'It fights with the pilum, the scorpio and the onager and locks shields in the testudo, and the game gives a line of real history for each soldier and weapon, '
            . 'like the pilum\'s soft iron shank bending on impact so it could not be thrown back.',
        'idea' => 'a video on how a legion was organised and fought, with the game showing the formation, the testudo and the siege weapons as you talk',
    ],
];

// The emails to a gaming channel about Legionus Maximus when the creator streams on Twitch, which lead with their chat joining the legion and say the music is free to stream.
const SLOWSUNDAY_CREATOR_LEGIONUS_STREAMER_TEMPLATES = [
    ['Your chat as a Roman legion', <<<'TXT'
Hi {name},

I'm Evan, and I make small games on my own at Slow Sunday Games. One of them is {game}, {pitch}.

It has a feature I think suits a channel like yours: your chat is your legion. Viewers type !join and they fight as named soldiers in your legion. Chat can also vote on the gods' choice and on every fifth level-up, and when enough of chat types !elite, they send an elite barbarian at you. There are leaderboards, and a daily march everyone can try.

The music is all CC0, so it's free to stream and monetise.

I'd love to give you a free copy: {link}

You don't owe me anything. You're free to monetise any video or stream of it, and I'll send you {codes} codes for the game in a separate email to give away to your viewers.

Screenshots and art are in the press kit: {press}
TXT],
    ['Let your viewers join the legion in {game}', <<<'TXT'
Hi {name},

My name is Evan. I'm a solo developer, and I made {game}, {pitch}.

On Twitch, your chat becomes your legion. Viewers type !join in chat and become named soldiers in the legion on your screen, and they get to vote too: on the gods' choice, and on every fifth level-up. When enough of chat types !elite, they send an elite barbarian at you. It also has leaderboards and a daily march.

All of the game's music is CC0, so it's free to stream and monetise, with nothing to mute.

Here is a free copy if you'd like to try it: {link}

You owe me nothing, and any stream or video you make is yours to monetise. I'll also email you {codes} codes for the game, for a giveaway to your viewers if you like.

The press kit has screenshots and art for thumbnails: {press}
TXT],
    ['Would your chat like to fight in {game}?', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio. I'd like to offer you a free copy of {game}, {pitch}.

If you stream it, your chat can be part of the legion. Viewers type !join and fight as named soldiers, so the men on screen are the people watching. Chat votes on the gods' choice and on every fifth level-up, and if enough of chat types !elite, they send an elite barbarian your way. There are leaderboards and a daily march too.

The music is CC0, which means it's free to stream and monetise.

Here's where to get your copy: {link}

Play it, stream it or don't: you owe me nothing either way, and any video is yours to monetise. I'll send you {codes} codes for your viewers in a separate email too.

Screenshots and art are in the press kit: {press}
TXT],
    ['A free copy of {game}, made for streaming', <<<'TXT'
Hi {name},

I make games about ancient Rome by myself, and I'd like to send you one of them. It's called {game}: {pitch}.

I built it so a stream can play along. Your viewers type !join in Twitch chat and fight in your legion as named soldiers, and chat can vote on the gods' choice and on every fifth level-up. The music is all CC0, so it's free to stream and monetise.

Your copy is free: {link}

You don't owe me a stream or anything else, and anything you make is yours to monetise. In a separate email I'll send you {codes} codes so some of your viewers can win a copy too.

The press kit has screenshots and art: {press}
TXT],
];

/**
 * The emails to choose from by audience, as [subject, body] with {name}, {game}, {pitch}, {companion}, {history}, {idea}, {link}, {codes}, {installs} and {press} filled in when sent.
 * Legionus Maximus gets its own emails for gaming channels that stream on Twitch, the only chat the game reads.
 *
 * @return array<string, list<array{0:string, 1:string}>>
 */
function slowsunday_creator_templates(string $gameId = '', bool $twitch = false): array
{
    $templates = slowsunday_creator_generic_templates();
    if ($gameId === 'legionus' && $twitch) {
        $templates['games'] = SLOWSUNDAY_CREATOR_LEGIONUS_STREAMER_TEMPLATES;
    }
    return $templates;
}

/**
 * The emails every game shares.
 *
 * @return array<string, list<array{0:string, 1:string}>>
 */
function slowsunday_creator_generic_templates(): array
{
    return [
        'games' => [
            ['A free copy of {game} for you', <<<'TXT'
Hi {name},

I'm Evan, and I make small games on my own at Slow Sunday Games. One of them is {game}, {pitch}.

I'd love to give you a free copy. You can download it here: {link}

You don't owe me anything. If you do make a video, you're free to monetise it, and I'll send you {codes} codes for the game in a separate email to give away to your viewers.

Screenshots and art are in the press kit: {press}
TXT],
            ['{game}: a free copy for your channel', <<<'TXT'
Hi {name},

My name is Evan. I'm a solo developer, and I made {game}, {pitch}.

I thought it might suit your channel, so here is a free copy if you would like one: {link}

You don't owe me anything, and you're welcome to monetise any video you make of it. I'll also email you {codes} codes for the game separately, for a giveaway to your viewers if you like.

The press kit has screenshots and art: {press}
TXT],
            ['Would you like to try {game}?', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio. I'd like to offer you a free copy of {game}, {pitch}.

Here's where to get it: {link}

Play it, make a video or don't: you owe me nothing either way, and any video is yours to monetise. I'll send you {codes} codes for your viewers in a separate email too.

Screenshots and art for thumbnails are in the press kit: {press}
TXT],
            ['A free copy of {game}', <<<'TXT'
Hi {name},

I make games about ancient Rome by myself, and I'd like to send you one of them. It's called {game}: {pitch}.

Your copy is free, and you can download it here: {link}

You don't owe me a video or anything else. If you make one, you're free to monetise it, and I'll send you {codes} codes in a separate email so some of your viewers can play it too.

The press kit has screenshots and art: {press}
TXT],
            ['{game} for your channel', <<<'TXT'
Hi {name},

I'm Evan, a solo game developer. I think {game} could be a good fit for your channel. It's {pitch}.

If you'd like to play it, your copy is free: {link}

You owe me nothing, and any video you make is yours to monetise. In a separate email I'll send you {codes} codes for the game, so your viewers can win a copy too.

Everything for thumbnails is in the press kit, with screenshots and art: {press}
TXT],
        ],
        'history' => [
            ['{game}: real Roman history in a game', <<<'TXT'
Hi {name},

I'm Evan, a solo developer, and I make games set in ancient Rome. I think {game} might interest you and your viewers because of the history in it. {history}

A video idea, if it appeals: {idea}.

I'd love to give you a free copy: {link}

You owe me nothing, and you're free to monetise any video of it. I'll also send you {codes} codes for the game in a separate email, to give away to your viewers.

Screenshots and art are in the press kit: {press}
TXT],
            ['A free copy of {game}, for a history channel', <<<'TXT'
Hi {name},

I make small games about Roman life on my own at Slow Sunday Games, and I'd like to offer you a free copy of {game}. {history}

One idea for your channel: {idea}.

You can download it here: {link}

You don't owe me anything for it, and any video you make is yours to monetise. In a separate email I'll send you {codes} codes for the game to give away to your viewers.

The press kit has screenshots and art: {press}
TXT],
            ['{game} and the history behind it', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio. I'm writing to a few Roman history channels about {game}, because of the history in it. {history}

If it's useful, here's a video idea: {idea}.

Your copy is free: {link}

You owe me nothing, and you're free to monetise any video you make. I'll also send you {codes} codes for the game in a separate email so your viewers can play it too.

Screenshots and art are in the press kit: {press}
TXT],
        ],
        'study' => [
            ['{game} for your study streams', <<<'TXT'
Hi {name},

I'm Evan, and I make small games on my own at Slow Sunday Games. One of them is {game}, {companion}.

I wondered if you would like to keep it running in that strip along the bottom of your screen during your streams. It plays itself, so it never pulls you away from your work, and it is calm enough to sit quietly under a study session.

Here is a free copy if you'd like to try it: {link}

You don't owe me anything. If it suits your streams, I can also send you {codes} codes for the game to give away to your viewers.

Screenshots and art are in the press kit: {press}
TXT],
            ['A calm game for the bottom of your stream', <<<'TXT'
Hi {name},

My name is Evan. I'm a solo developer, and I made {game}, {companion}.

I think it could sit nicely in that strip at the bottom of your screen while you study or work on stream. It plays itself, so there is nothing to click while you focus, and your viewers get something gentle to glance at.

Your copy is free: {link}

You owe me nothing either way. If you do keep it on screen, I'd be happy to send you {codes} codes for your viewers too.

The press kit has screenshots and art: {press}
TXT],
            ['Would {game} fit your work with me streams?', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio. I'd like to offer you a free copy of {game}, {companion}.

Would you keep it running in the strip at the bottom of your screen during your streams? It plays itself and stays quiet, so it fits a calm focus session without taking anything away from it.

Here's where to get it: {link}

There's no catch and nothing you owe me. If you like it, I can send you {codes} codes for a giveaway to your viewers.

Screenshots and art are in the press kit: {press}
TXT],
        ],
        'productivity' => [
            ['A calm companion for working days', <<<'TXT'
Hi {name},

I'm Evan, and I make small games on my own at Slow Sunday Games. I came across your writing on focus and working well, and I thought one of my games might interest you.

It's called {game}: {companion}. It's meant as a calm companion for the working day rather than something that pulls you away from it.

I'd love to give you a free copy to try: {link}

You don't owe me anything. If you find it helps and want to mention it to your readers, I can also send you {codes} codes for a giveaway.

Screenshots and art are in the press kit: {press}
TXT],
            ['{game}: a game that plays while you work', <<<'TXT'
Hi {name},

My name is Evan. I'm a solo developer, and I made {game}, {companion}.

Because it sits quietly in a strip at the bottom of the screen, it suits people who like a little company while they work, a bit like music in the background.

Here is a free copy if you'd like to try it: {link}

You owe me nothing. If you think your readers would enjoy it, you're welcome to mention it, and I'd be happy to send you {codes} codes to give away.

The press kit has screenshots and art: {press}
TXT],
            ['A free copy of {game}, for a remote work day', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio. I'd like to offer you a free copy of {game}, {companion}.

Plenty of people who work from home keep something calm in the corner of the screen. This is meant to be that, and it never asks for attention while you focus.

Your copy is free: {link}

There's nothing you owe me. If it earns a mention to your readers, I can send you {codes} codes for them too.

Screenshots and art are in the press kit: {press}
TXT],
        ],
        'classroom' => [
            ['A free classroom copy of {game}', <<<'TXT'
Hi {name},

I'm Evan, a solo developer in Saskatoon, Canada, and I make games set in ancient Rome. I think {game} could be useful in a Latin or classics class because of the real history in it. {history}

Below is a free classroom code that works on up to {installs} computers, so a whole class can play it. I've also given this email address the full game so you can try it first. Download it from {link} and the steps are at the bottom of this email.

You don't owe me anything. If you think it would help, would you share it with your students, your members or the schools you work with?
TXT],
            ['{game}: real Roman history for your students', <<<'TXT'
Hi {name},

I'm Evan, and I make small games about Roman life on my own at Slow Sunday Games in Saskatoon, Canada. I'm writing to a few classics teachers about {game}. {history}

At the bottom of this email is a free classroom code that works on up to {installs} computers. To try it first, I've given this email address the full game. Download it from {link} and the steps are at the bottom of this email.

There's no charge and nothing you owe me. If it fits your lessons, would you share it with your students, your members or the schools you work with?
TXT],
            ['A Roman history game for your class', <<<'TXT'
Hi {name},

I'm Evan from Slow Sunday Games, a one-person studio in Saskatoon, Canada. {game} follows real Roman history, and I thought it might be a fun way for students to see it. {history}

If you'd like it for a class, at the bottom of this email is a free classroom code that works on up to {installs} computers. This email address already has the full game: download it from {link} and follow the steps at the bottom of this email.

You owe me nothing either way. If it's useful, I'd be grateful if you shared it with your students, your members or the schools you work with.
TXT],
        ],
    ];
}

/**
 * The audience as stored, with anything unknown treated as a gaming channel.
 */
function slowsunday_creator_audience(mixed $audience): string
{
    $audience = strtolower(trim((string) $audience));
    return isset(SLOWSUNDAY_CREATOR_AUDIENCES[$audience]) ? $audience : 'games';
}

/**
 * Whether the text links someone's Twitch channel, as a channel description or a note does with "twitch.tv/name".
 */
function slowsunday_links_twitch(string $text): bool
{
    return preg_match('#twitch\.tv/(?!directory\b|videos\b)[a-z0-9_]{4,25}#i', $text) === 1;
}

/**
 * The first email for a creator, one of the templates for their kind of channel picked at random, never the same as $current when another is left.
 *
 * @return array{subject:string, body:string}
 */
function slowsunday_creator_email(array $creator, array $game, string $current = '', bool $twitch = false): array
{
    $audience = slowsunday_creator_audience($creator['audience'] ?? '');
    $fill = [
        '{name}' => trim((string) $creator['name']),
        '{game}' => $game['name'],
        '{pitch}' => SLOWSUNDAY_CREATOR_PITCHES[$game['id']],
        '{companion}' => SLOWSUNDAY_CREATOR_COMPANIONS[$game['id']] ?? SLOWSUNDAY_CREATOR_PITCHES[$game['id']],
        '{history}' => SLOWSUNDAY_CREATOR_HISTORY[$game['id']]['history'],
        '{idea}' => SLOWSUNDAY_CREATOR_HISTORY[$game['id']]['idea'],
        '{link}' => $game['page_url'] . '?from=creator-' . $creator['id'],
        '{codes}' => (string) SLOWSUNDAY_GIVEAWAY_COPIES,
        '{installs}' => (string) SLOWSUNDAY_CLASSROOM_CODE_INSTALLS,
        '{press}' => $game['press_url'],
    ];
    $emails = [];
    foreach (slowsunday_creator_templates($game['id'], $twitch)[$audience] as [$subject, $body]) {
        $emails[] = ['subject' => strtr($subject, $fill), 'body' => strtr(str_replace("\r\n", "\n", $body), $fill)];
    }
    $others = array_values(array_filter($emails, fn (array $email): bool => $email['body'] !== $current));
    $choices = $others ?: $emails;
    return $choices[random_int(0, count($choices) - 1)];
}
