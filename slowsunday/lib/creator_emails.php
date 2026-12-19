<?php
// The first email to a creator, written ahead of time so it never states anything untrue about the game or how to get it.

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

/**
 * The emails to choose from, as [subject, body] with {name}, {game}, {pitch}, {history}, {idea}, {link}, {codes} and {press} filled in when sent.
 *
 * @return array{games: list<array{0:string, 1:string}>, history: list<array{0:string, 1:string}>}
 */
function slowsunday_creator_templates(): array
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

There are no strings attached, and you're welcome to monetise any video you make of it. I'll also email you {codes} codes for the game separately, for a giveaway to your viewers if you like.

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

There are no strings attached, and any video you make is yours to monetise. In a separate email I'll send you {codes} codes for the game to give away to your viewers.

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
    ];
}

/**
 * The first email for a creator, one of the templates for their kind of channel picked at random, never the same as $current when another is left.
 *
 * @return array{subject:string, body:string}
 */
function slowsunday_creator_email(array $creator, array $game, string $current = ''): array
{
    $audience = ($creator['audience'] ?? 'games') === 'history' ? 'history' : 'games';
    $fill = [
        '{name}' => trim((string) $creator['name']),
        '{game}' => $game['name'],
        '{pitch}' => SLOWSUNDAY_CREATOR_PITCHES[$game['id']],
        '{history}' => SLOWSUNDAY_CREATOR_HISTORY[$game['id']]['history'],
        '{idea}' => SLOWSUNDAY_CREATOR_HISTORY[$game['id']]['idea'],
        '{link}' => $game['page_url'] . '?from=creator-' . $creator['id'],
        '{codes}' => (string) SLOWSUNDAY_GIVEAWAY_COPIES,
        '{press}' => $game['press_url'],
    ];
    $emails = [];
    foreach (slowsunday_creator_templates()[$audience] as [$subject, $body]) {
        $emails[] = ['subject' => strtr($subject, $fill), 'body' => strtr(str_replace("\r\n", "\n", $body), $fill)];
    }
    $others = array_values(array_filter($emails, fn (array $email): bool => $email['body'] !== $current));
    $choices = $others ?: $emails;
    return $choices[random_int(0, count($choices) - 1)];
}
