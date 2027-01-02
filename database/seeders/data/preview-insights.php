<?php

// Hand-written stand-ins for instructor insights and chat, so previews need no OpenAI key.
// Keys under "insights" are personality ids (0 is the exam author, see config/personalities.php).
// Senior Chief Drago (3) is left out on purpose, so the "not summoned yet" state is visible.

return [
    'insights' => [
        0 => 'Think about **charge**. Water is lopsided, and that lopsidedness does almost all of the work here.',
        1 => <<<'TEXT'
Ooh, I love this one! Picture a water molecule as a tiny boomerang with a slightly negative elbow and two slightly positive tips.

Drop a salt crystal in and those little boomerangs swarm it: elbows grab the positive sodium, tips grab the negative chloride, and off they go!
TEXT,
        2 => <<<'TEXT'
Two facts carry this question.

1. Water is polar. Oxygen pulls the shared electrons toward itself.
2. Water forms hydrogen bonds with other polar substances.

The molecule is bent, not linear, and it has no stash of free electrons. Oil stays separate for a reason.
TEXT,
    ],

    'chat_personality' => 2,

    // [sent by the learner, message]
    'chat' => [
        [false, 'Hello there. Professor Bamboo at your service. What would you like to untangle?'],
        [true, 'If water is the universal solvent, why does it not dissolve oil? I mix them every time I make salad dressing and they always separate again.'],
        [false, "Because \"universal\" is generous advertising. Oil molecules are nonpolar, so water has nothing to grip.\n\nWater molecules would rather hold on to each other, and the oil is pushed aside."],
        [true, 'So "like dissolves like"?'],
        [false, 'Exactly. Polar with polar, nonpolar with nonpolar. Your salad has been teaching you chemistry all along.'],
    ],
];
