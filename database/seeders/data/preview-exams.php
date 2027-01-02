<?php

// Hand-written sample exams for PreviewSeeder. Each answer is [text, is correct].

$pairs = fn (string $list) => collect(explode(',', $list))
    ->mapWithKeys(fn (string $pair) => [trim(explode('=', $pair)[0]) => trim(explode('=', $pair)[1])])
    ->all();

return [
    'elements' => [
        'name' => 'Elements and Their Symbols',
        'description' => 'Chemistry basics: atoms, bonds and the symbols of the periodic table. Includes a few deliberately long questions and answers, so you can check how they wrap on a narrow phone screen as well as on a wide monitor.',
        'public' => true,
        'lessons' => ['Atoms and Bonds', 'Symbols'],
        'questions' => [
            // Must stay first: PreviewSeeder attaches the insights and chat to it.
            [
                'lesson' => 'Atoms and Bonds',
                'text' => "Water is often called the \"universal solvent\".\n\nWhich of these statements about a water molecule help explain why? **Choose all that apply.**",
                'answers' => [
                    ["The molecule is polar: the oxygen end carries a partial negative charge and each hydrogen end a partial positive charge,\nso water molecules can surround both positive and negative ions and pull them away from a crystal.", true],
                    ["Water molecules form hydrogen bonds,\nwhich lets them interact strongly with many other polar substances such as sugars and alcohols.", true],
                    ['A water molecule is perfectly linear and carries no partial charges anywhere.', false],
                    ['Water contains free electrons that dissolve every material it touches, including oils and waxes.', false],
                ],
            ],
            ['lesson' => 'Atoms and Bonds', 'text' => 'Which particle in an atom carries a negative charge?', 'answers' => [['Electron', true], ['Proton', false], ['Neutron', false], ['Nucleus', false]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'What does the atomic number of an element count?', 'answers' => [['Protons in the nucleus', true], ['Neutrons in the nucleus', false], ['Protons plus neutrons', false], ['Electron shells', false]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'Which of these are noble gases? Choose all that apply.', 'answers' => [['Helium', true], ['Neon', true], ['Argon', true], ['Nitrogen', false], ['Chlorine', false]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'What kind of bond forms when two atoms share a pair of electrons?', 'answers' => [['Covalent', true], ['Ionic', false], ['Metallic', false], ['Hydrogen', false]]],
            [
                'lesson' => 'Atoms and Bonds',
                'text' => 'Which description of an ionic compound is correct?',
                'answers' => [
                    ["Electrons move from one atom to another, producing oppositely charged ions.\nThose ions attract each other and stack into a repeating lattice,\nwhich is why table salt forms crystals and melts only at a high temperature.", true],
                    ["Atoms share electrons equally and form small separate molecules.\nThe molecules attract each other only weakly,\nso the substance is usually a gas at room temperature.", false],
                    ["Metal atoms release electrons into a shared sea,\nwhich lets the solid conduct electricity and be hammered into sheets.", false],
                ],
            ],
            ['lesson' => 'Atoms and Bonds', 'text' => 'Name the lightest element.', 'answers' => [['Hydrogen', true]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'What is the pH of pure water at 25 °C?', 'answers' => [['7', true], ['0', false], ['1', false], ['14', false]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'Isotopes of an element differ in their number of what?', 'answers' => [['Neutrons', true], ['Protons', false], ['Electrons in a neutral atom', false], ['Valence shells', false]]],
            ['lesson' => 'Atoms and Bonds', 'text' => 'Which of these are diatomic as gases at room temperature? Choose all that apply.', 'answers' => [['Oxygen', true], ['Nitrogen', true], ['Helium', false], ['Neon', false]]],
        ],
        'groups' => [
            [
                'name' => 'Chemical symbols',
                'question' => 'What is the chemical symbol for this element?',
                'lesson' => 'Symbols',
                'pairs' => $pairs('Hydrogen=H, Helium=He, Lithium=Li, Beryllium=Be, Boron=B, Carbon=C, Nitrogen=N, Oxygen=O, Fluorine=F, Neon=Ne, Sodium=Na, Magnesium=Mg, Aluminium=Al, Silicon=Si, Phosphorus=P, Sulfur=S, Chlorine=Cl, Argon=Ar, Potassium=K, Calcium=Ca, Titanium=Ti, Chromium=Cr, Manganese=Mn, Iron=Fe, Cobalt=Co, Nickel=Ni, Copper=Cu, Zinc=Zn, Arsenic=As, Bromine=Br, Krypton=Kr, Silver=Ag, Tin=Sn, Iodine=I, Xenon=Xe, Barium=Ba, Tungsten=W, Platinum=Pt, Gold=Au, Mercury=Hg, Lead=Pb, Uranium=U'),
            ],
        ],
    ],

    'capitals' => [
        'name' => 'World Capitals',
        'description' => 'Fifty countries and their capital cities.',
        'public' => true,
        'groups' => [
            [
                'name' => 'Capitals',
                'question' => 'What is the capital city of this country?',
                'pairs' => $pairs('Argentina=Buenos Aires, Australia=Canberra, Austria=Vienna, Belgium=Brussels, Brazil=Brasília, Bulgaria=Sofia, Canada=Ottawa, Chile=Santiago, China=Beijing, Colombia=Bogotá, Croatia=Zagreb, Cuba=Havana, Czechia=Prague, Denmark=Copenhagen, Egypt=Cairo, Estonia=Tallinn, Ethiopia=Addis Ababa, Finland=Helsinki, France=Paris, Germany=Berlin, Ghana=Accra, Greece=Athens, Hungary=Budapest, Iceland=Reykjavík, India=New Delhi, Indonesia=Jakarta, Iran=Tehran, Iraq=Baghdad, Ireland=Dublin, Italy=Rome, Jamaica=Kingston, Japan=Tokyo, Jordan=Amman, Kenya=Nairobi, Latvia=Riga, Lithuania=Vilnius, Mexico=Mexico City, Morocco=Rabat, Nepal=Kathmandu, Netherlands=Amsterdam, New Zealand=Wellington, Norway=Oslo, Peru=Lima, Philippines=Manila, Poland=Warsaw, Portugal=Lisbon, Spain=Madrid, Sweden=Stockholm, Thailand=Bangkok, Uruguay=Montevideo'),
            ],
        ],
    ],

    'kitchen' => [
        'name' => 'Kitchen Safety: a private draft with a very long title',
        'description' => 'Unpublished draft. Only its author and an admin should be able to see this.',
        'public' => false,
        'questions' => [
            [
                'text' => "A pan of oil on the hob catches fire.\n\nWhat should you do first?",
                'answers' => [
                    ["Turn off the heat if you can reach it safely,\ncover the pan with a metal lid or a fire blanket,\nand leave it covered until it has cooled completely.", true],
                    ["Carry the pan to the sink\nand run cold water into it\nuntil the flames stop.", false],
                    ["Open every window and fan the flames\nwith a tea towel to blow them out.", false],
                ],
            ],
            ['text' => 'How long should you wash your hands before handling food?', 'answers' => [['At least 20 seconds', true], ['2 seconds', false], ['5 seconds', false]]],
            ['text' => 'Which of these belong on a separate chopping board from salad? Choose all that apply.', 'answers' => [['Raw chicken', true], ['Raw fish', true], ['Washed lettuce', false], ['Bread', false]]],
        ],
    ],

    'notes' => [
        'name' => 'My Study Notes: Git Commands',
        'description' => 'A small private set owned by the learner.',
        'public' => false,
        'questions' => [
            ['text' => 'Which command creates a new branch and switches to it?', 'answers' => [['git switch -c name', true], ['git branch -d name', false], ['git merge name', false]]],
            ['text' => 'Which command shows what is staged for the next commit?', 'answers' => [['git diff --staged', true], ['git log', false], ['git stash', false]]],
            ['text' => 'Which of these change the remote repository? Choose all that apply.', 'answers' => [['git push', true], ['git push --delete origin name', true], ['git fetch', false], ['git commit', false]]],
        ],
    ],
];
