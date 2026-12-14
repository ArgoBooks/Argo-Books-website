<?php

const PIXELTWIN_SLEEP_WORDS = 'sleeping peacefully, breathing slowly: the body gently rises and falls with each breath, otherwise completely still';

const PIXELTWIN_BODY_WORDS = [
    'walker' => [
        'draw_pose' => 'standing on all four legs',
        'pose' => null,
        'idle' => null,
        'walk' => null,
        'run' => null,
        'sit' => 'sits down on its haunches: lowers its hips to the ground while the front legs stay straight, then holds the sitting pose still',
        'pounce' => 'crouches low with its front end down and hips up, wiggles, then leaps forward in a playful pounce and lands on its front paws',
        'happy' => 'wiggles with excitement, wagging its tail hard from side to side and bouncing up and down on its front paws',
        'liedown' => 'lies down on the ground, curls up into a ball with its tail wrapped around its body and its head tucked in, and closes its eyes to sleep',
        'sleep' => PIXELTWIN_SLEEP_WORDS,
        'sleep_pose' => 'lying curled up asleep with its eyes closed',
        'land' => 'comes down from the leap, lands on its front paws, then its back paws, and settles back into a relaxed standing pose',
        'land_pose' => 'mid-air, leaping forward with legs stretched out',
    ],
    'bird' => [
        'draw_pose' => 'perched upright on two feet',
        'pose' => 'standing upright on two feet',
        'idle' => 'breathes gently and bobs its head up and down a few times while standing in place, its feet and tail staying still',
        'walk' => 'hops forward with both feet together in small quick hops, its tail bouncing with each hop',
        'run' => 'hops forward quickly in big hops, flapping its wings with each hop',
        'sit' => 'fluffs up its feathers and settles down low over its feet, then holds still',
        'pounce' => 'flutters up off the ground with its wings open and lunges forward',
        'happy' => 'bobs its head and flaps its wings with excitement while hopping on the spot',
        'liedown' => 'fluffs up its feathers, settles low over its feet, turns its head back and tucks its beak into the feathers of its back, and closes its eyes to sleep',
        'fly' => 'flies forward with its wings beating up and down, its body level and its legs tucked up',
        'sleep' => PIXELTWIN_SLEEP_WORDS,
        'sleep_pose' => 'fluffed up and settled low, asleep with its head turned back and its beak tucked into its back feathers',
        'land' => 'comes down from the flutter, folds its wings, lands on both feet and settles back into a relaxed standing pose',
        'land_pose' => 'mid-air, fluttering forward with its wings open',
    ],
    'crawler' => [
        'draw_pose' => 'low to the ground, stretched out',
        'pose' => 'standing low on four short legs',
        'idle' => 'flicks its tongue in and out a few times and breathes gently, its body and tail staying still',
        'walk' => 'scurries forward quickly on its four short legs, its body and tail swaying from side to side',
        'run' => 'dashes forward very fast on its four short legs, its body and tail whipping from side to side',
        'sit' => 'lowers its belly to the ground with its legs tucked in at its sides, then holds still',
        'pounce' => 'draws its head back, then lunges forward with its head and neck stretched out',
        'happy' => 'sways its head from side to side with excitement',
        'liedown' => 'lowers its belly flat onto the ground, rests its chin on the ground, and closes its eyes to sleep',
        'sleep' => PIXELTWIN_SLEEP_WORDS,
        'sleep_pose' => 'lying flat on its belly with its chin on the ground, asleep with its eyes closed',
        'land' => 'draws its head back and settles into a relaxed resting pose',
        'land_pose' => 'lunging forward with its head stretched out',
    ],
];

const PIXELTWIN_STYLE_WORDS = [
    'small' => [
        'sit' => 'sits up on its back legs with its front paws held up near its chest, then holds still',
        'pounce' => 'crouches low, wiggles, then hops forward in a quick playful leap and lands on its front paws',
        // A small pet that hops for joy leaves the ground for half the clip, so it wiggles with its feet down.
        'happy' => 'wiggles its body with excitement and bobs its head while standing in place, its feet staying on the ground',
        'liedown' => 'lies down flat on its belly with its legs tucked under its body, rests its chin on the ground, and closes its eyes to sleep',
        'sleep_pose' => 'lying flat on its belly asleep with its eyes closed',
    ],
    'hoofed' => [
        'sit' => 'lowers its head to sniff the ground, then holds that pose still',
        'pounce' => 'lowers its head, then kicks up its back legs in a playful buck and springs forward',
        'happy' => 'prances on the spot with excitement, tossing its head and flicking its tail',
        'liedown' => 'folds its legs and lies down on its belly with its legs tucked under its body, lowers its head, and closes its eyes to sleep',
        'sleep_pose' => 'lying on its belly with its legs tucked under its body, asleep with its eyes closed',
        'land' => 'comes down from the buck, lands on its front hooves, then its back hooves, and settles back into a relaxed standing pose',
        'land_pose' => 'mid-air in a playful buck with its back legs kicked up',
    ],
];

// A small bird that flaps on every hop of its run throws its wings across the picture, so these hop with folded wings.
const PIXELTWIN_SMALL_BIRD_WORDS = [
    'run' => 'hops forward quickly in big hops, its wings staying folded against its body',
];

// A bird that hops high leaves the ground for half its run, so these hop low.
const PIXELTWIN_LOW_HOP_RUN = 'hops forward quickly in low quick hops, its feet staying close to the ground and its wings staying folded against its body';

// A small pet's high leap can end its pounce still in the air, so these leap low.
const PIXELTWIN_SMALL_PET_POUNCE = 'crouches low, wiggles, then hops forward in a quick low playful leap and lands on its front paws';

// A small pet's low leap can still end in the air, so these take one short hop that lands.
const PIXELTWIN_SMALL_PET_HOP = 'crouches low, wiggles, then hops forward in one short low playful hop and lands back on the ground on all four paws';

// The cat template's running motion can lift a round small pet off the ground or stretch it long, so these scurry.
const PIXELTWIN_SMALL_PET_RUN = 'scurries forward fast on its short legs in quick little steps, its round body staying low to the ground and keeping the same shape';

const PIXELTWIN_CHICKEN_WORDS = [
    'run' => 'runs forward fast on its two feet in quick steps, leaning forward, its wings staying folded against its body',
    'liedown' => 'fluffs up its feathers and settles down onto the ground with its legs tucked under its round body, pulls its head in close, and closes its eyes to sleep',
    'sleep_pose' => 'settled down on the ground with its legs tucked under its body, asleep with its eyes closed',
];

// The horse template's running motion can gallop off the ground or float above it, so a hoofed pet whose template run fails its test trots with its hooves down.
const PIXELTWIN_HOOFED_RUN = 'trots forward quickly in fast short steps, its back staying level and its hooves staying close to the ground';

// A hoofed pet that prances for joy can jump off the ground, so these toss their heads standing in place.
const PIXELTWIN_HOOFED_HAPPY = 'tosses its head and flicks its tail with excitement while standing in place, its hooves staying on the ground';

// A hoofed pet's buck can leave it standing above the ground at the end, so its landing says where the hooves go.
const PIXELTWIN_HOOFED_LAND = 'comes down from the buck, lands on its front hooves, then its back hooves, and settles back into a relaxed standing pose with all four hooves on the ground';

/** Each animal's own words, laid over its body's and its style's. */
const PIXELTWIN_ANIMAL_WORDS = [
    // The cat template draws a tall, long-legged cat with big ears unless the prompt says otherwise.
    'cat' => ['draw_pose' => 'standing on all four legs, with a house cat\'s build: a body clearly longer than it is tall and legs shorter than its body, keeping the ears\' size and shape from the photo'],
    'dog' => ['liedown' => 'lies down on the ground, curls up with its head resting on its front paws and its tail wrapped around its body, and closes its eyes to sleep'],
    'rabbit' => ['pounce' => 'crouches low, wiggles, then hops forward in a quick playful leap and lands on its front paws, its ears keeping their shape'],
    'guinea_pig' => [
        'run' => 'scurries forward fast on its short legs in quick little steps, its round body staying low to the ground',
        'sit' => 'settles into a round loaf with its feet tucked under its body, then holds still',
    ],
    'hamster' => ['run' => PIXELTWIN_SMALL_PET_RUN],
    'ferret' => ['pounce' => PIXELTWIN_SMALL_PET_POUNCE],
    'chinchilla' => [
        'idle' => 'breathes slowly while standing in place: its body gently rises and falls with each breath, otherwise completely still',
        'run' => PIXELTWIN_SMALL_PET_RUN,
    ],
    'rat' => ['pounce' => PIXELTWIN_SMALL_PET_POUNCE],
    'hedgehog' => [
        'run' => PIXELTWIN_SMALL_PET_RUN,
        'sit' => 'settles into a round loaf with its feet tucked under its body, then holds still',
        'pounce' => PIXELTWIN_SMALL_PET_HOP,
    ],
    'gerbil' => ['pounce' => PIXELTWIN_SMALL_PET_POUNCE],
    'mouse' => ['pounce' => PIXELTWIN_SMALL_PET_HOP, 'run' => PIXELTWIN_SMALL_PET_RUN],
    'horse' => ['run' => PIXELTWIN_HOOFED_RUN],
    'donkey' => [
        'run' => 'walks forward quickly in brisk even steps, its back staying level, its hooves staying close to the ground and its tail hanging still behind it',
        'happy' => PIXELTWIN_HOOFED_HAPPY,
        'sleep' => 'sleeping peacefully, breathing slowly: the body gently rises and falls with each breath, its legs staying tucked out of sight under its body, otherwise completely still',
    ],
    'llama' => [
        'run' => PIXELTWIN_HOOFED_RUN,
        'sit' => 'folds its legs and settles down onto its belly with its long neck held upright, then holds still',
        'happy' => PIXELTWIN_HOOFED_HAPPY,
    ],
    'goat' => [
        'run' => 'trots forward quickly in fast short steps without pausing, its back staying level and its hooves staying close to the ground',
        'happy' => 'nods its head twice with excitement while standing in place, its hooves, body and horns staying still',
    ],
    'sheep' => [
        'run' => PIXELTWIN_HOOFED_RUN,
        'sleep' => 'sleeping peacefully, breathing slowly: the body gently rises and falls with each breath, its fluffy wool staying smooth, otherwise completely still',
        'land' => PIXELTWIN_HOOFED_LAND,
    ],
    'pig' => [
        'walk' => 'walks forward in small steady steps, its body staying level and its head held still',
        'land' => PIXELTWIN_HOOFED_LAND,
    ],
    'budgie' => [
        'sit' => 'settles down low over its feet with its wings folded against its body, then holds still',
        'liedown' => 'settles low over its feet with its wings folded, sinks its head down into its fluffed-up shoulders, and closes its eyes to sleep',
        'sleep_pose' => 'settled low over its feet with its head sunk into its fluffed-up shoulders, asleep with its eyes closed',
    ] + PIXELTWIN_SMALL_BIRD_WORDS,
    'cockatiel' => PIXELTWIN_SMALL_BIRD_WORDS,
    'parrot' => ['walk' => 'waddles forward on its two feet, its body rocking gently from side to side with each step'],
    'canary' => [
        'run' => PIXELTWIN_LOW_HOP_RUN,
        'happy' => 'flaps its wings with excitement and bobs its head while standing in place, its feet staying on the ground',
    ],
    // Chickens stay on the ground, so they get no flying clip.
    'chicken' => [
        'pose' => 'standing on two feet',
        'fly' => null,
        'idle' => 'bobs its head forward and back a few times while standing in place, its feet staying still',
        'walk' => 'waddles forward on its two feet, bobbing its head forward and back with each step',
        'happy' => 'flaps its wings with excitement and bobs its head while standing in place, its feet staying on the ground',
    ] + PIXELTWIN_CHICKEN_WORDS,
    'duck' => [
        'pose' => 'standing on two webbed feet',
        'walk' => 'waddles forward on its two webbed feet in short flat steps, its body rocking from side to side, its feet staying close to the ground',
        'run' => 'waddles forward quickly in short fast steps, its body rocking from side to side and a webbed foot touching the ground in every step',
        'happy' => 'flaps its wings with excitement and bobs its head while standing in place, its feet staying on the ground',
    ] + PIXELTWIN_CHICKEN_WORDS,
    'raven' => [
        'walk' => 'walks forward on its two feet in a steady strut, its head bobbing slightly with each step and its wings folded against its body',
        'run' => PIXELTWIN_LOW_HOP_RUN,
        'happy' => 'bobs its head, fluffs its throat feathers and flicks its wings with excitement while standing in place, its feet staying on the ground',
    ],
    'lizard' => [
        'idle' => 'flicks its tongue in and out a few times and breathes gently, its body, legs and tail staying still',
        'walk' => 'creeps forward slowly, moving one short leg at a time, its belly staying flat on the ground and its body and long tail keeping the same shape',
        'run' => 'scurries forward fast on its four short legs in quick little steps, its body staying low and the same length, its tail trailing behind',
    ],
    'turtle' => [
        'pose' => 'standing on four short legs',
        'idle' => 'breathes slowly: its body gently rises and falls with each breath and its head nods slightly, otherwise completely still',
        'walk' => 'crawls forward slowly, moving its short legs one at a time, its shell staying level',
        'run' => 'crawls forward quickly, moving its short legs one at a time in fast steps, its shell staying level',
        'sit' => 'pulls its legs in close and settles its shell onto the ground, then holds still',
        'liedown' => 'lowers its shell onto the ground, slowly pulls its head and legs part way into its shell, and closes its eyes to sleep',
        'sleep_pose' => 'resting on the ground with its head and legs pulled part way into its shell, asleep with its eyes closed',
        'head_in' => 'pulls its head and neck slowly back into the front of its shell until the head is hidden inside, its legs and shell staying still',
        'shell' => 'pulls its four legs and tail inside its shell, lowering the shell straight down until it rests on the ground; the shell keeps exactly the same size, shape and colours the whole time',
        'shell_pose' => 'standing on four short legs with its head pulled inside its shell',
    ],
    'snake' => [
        'pose' => 'lying stretched out along the ground with its head raised a little',
        'idle' => 'flicks its forked tongue in and out a few times, its body staying still',
        'walk' => 'glides slowly forward along the ground without changing the shape of its body',
        'run' => 'slithers forward fast, its body rippling in quick waves from head to tail',
        'sit' => 'coils its body into a loose round coil with its head raised on top, then holds still',
        'liedown' => 'coils its body up into a neat round pile lying flat on the ground, rests its head on top of its coils with its mouth closed, and closes its eyes to sleep',
        'sleep_pose' => 'coiled up in a round pile with its head resting on top, asleep with its eyes closed',
    ],
];

/** Every animal in display order: body, PixelLab template, word style, and whether players can make it yet. */
const PIXELTWIN_ANIMALS = [
    'cat' => ['body' => 'walker', 'template' => 'cat', 'style' => null, 'on' => true],
    'dog' => ['body' => 'walker', 'template' => 'dog', 'style' => null, 'on' => true],
    'rabbit' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'guinea_pig' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'hamster' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'ferret' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'chinchilla' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'rat' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'hedgehog' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'gerbil' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => true],
    'mouse' => ['body' => 'walker', 'template' => 'cat', 'style' => 'small', 'on' => false],
    'horse' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => true],
    'donkey' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => false],
    'llama' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => true],
    'goat' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => true],
    'sheep' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => true],
    'pig' => ['body' => 'walker', 'template' => 'horse', 'style' => 'hoofed', 'on' => true],
    'budgie' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'cockatiel' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'parrot' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'canary' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'chicken' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'duck' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'raven' => ['body' => 'bird', 'template' => 'custom', 'style' => null, 'on' => true],
    'lizard' => ['body' => 'crawler', 'template' => 'custom', 'style' => null, 'on' => false],
    'turtle' => ['body' => 'crawler', 'template' => 'custom', 'style' => null, 'on' => true],
    'snake' => ['body' => 'crawler', 'template' => 'custom', 'style' => null, 'on' => true],
];

/** @return string[] */
function pixeltwin_animal_ids(): array
{
    return array_keys(PIXELTWIN_ANIMALS);
}

/** @return string[] */
function pixeltwin_animals_on(): array
{
    return array_keys(array_filter(PIXELTWIN_ANIMALS, static fn(array $a): bool => $a['on']));
}

/**
 * @return array{id: string, body: string, template: string, start: string, on: bool, words: array<string, ?string>}
 * @throws RuntimeException for an id that is not in the list.
 */
function pixeltwin_animal(string $id): array
{
    $a = PIXELTWIN_ANIMALS[$id] ?? null;
    if ($a === null) {
        throw new RuntimeException('Unknown animal ' . $id);
    }
    $words = array_replace(
        PIXELTWIN_BODY_WORDS[$a['body']],
        $a['style'] === null ? [] : PIXELTWIN_STYLE_WORDS[$a['style']],
        PIXELTWIN_ANIMAL_WORDS[$id] ?? []
    );
    return [
        'id' => $id,
        'body' => $a['body'],
        'template' => $a['template'],
        'start' => $id === 'snake' ? 'north-east' : 'east',
        'on' => $a['on'],
        'words' => $words,
    ];
}
