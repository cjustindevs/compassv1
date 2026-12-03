<?php

/*
 * Project Dial-a-Friend (P-DAF): motto and history as written by P-DAF. Used by the landing page
 * (About P-DAF) and the signed-in Seeker's About P-DAF page, so both always match.
 *
 * label: shown on the landing page timeline. year/note: the Seeker page's year column.
 * state: 'paused' (the line went quiet) or 'reconnected' (back on the line); null otherwise.
 */
return [
    'motto' => 'Making a difference, one conversation at a time.',

    // Project Dial-a-Friend as of 2026 (provided by P-DAF).
    'stats' => [
        ['value' => '48', 'label' => 'peer-support sessions'],
        ['value' => '42', 'label' => 'individuals supported'],
        ['value' => '34', 'label' => 'trained volunteers'],
        ['value' => '4', 'label' => 'volunteers from outside DWCC'],
    ],

    // Official accounts. external: opens in a new tab.
    'links' => [
        ['name' => 'Facebook', 'handle' => 'project.dialafriend', 'url' => 'https://www.facebook.com/project.dialafriend', 'icon' => 'facebook', 'tone' => 'blue', 'external' => true],
        ['name' => 'TikTok', 'handle' => '@proj.dialafriend', 'url' => 'https://www.tiktok.com/@proj.dialafriend', 'icon' => 'tiktok', 'tone' => 'purple', 'external' => true],
        ['name' => 'Instagram', 'handle' => '@project.dialafriend', 'url' => 'https://www.instagram.com/project.dialafriend', 'icon' => 'instagram', 'tone' => 'purple', 'external' => true],
        ['name' => 'Email', 'handle' => 'qa.projectdialafriend@gmail.com', 'url' => 'mailto:qa.projectdialafriend@gmail.com', 'icon' => 'mail', 'tone' => 'teal', 'external' => false],
    ],

    'history' => [
        ['label' => 'November 28, 2021', 'year' => '2021', 'note' => 'Nov 28', 'tone' => 'teal', 'state' => null,
            'title' => 'The program begins',
            'text' => 'The DWCC School of Liberal Arts and School of Criminal Justice (SLA-SCJ) Department Officers launch Project Dial-a-Friend (P-DAF) under Ms. Rain Rhymes F. Abanador to provide emotional support during pandemic isolation.'],
        ['label' => '2022', 'year' => '2022', 'note' => null, 'tone' => 'blue', 'state' => null,
            'title' => 'Growing impact',
            'text' => 'P-DAF expands to serve local and international help seekers, with volunteers from outside DWCC also volunteering for P-DAF during the pandemic. Throughout these operations, the official Facebook page serves as the primary communication channel for seekers.'],
        ['label' => '2023', 'year' => '2023', 'note' => null, 'tone' => 'muted', 'state' => 'paused',
            'title' => 'Operational hiatus',
            'text' => 'Following a handover to new student officers, resource limitations and sustainability challenges lead to a year-long operational pause.'],
        ['label' => '2025', 'year' => '2025', 'note' => null, 'tone' => 'purple', 'state' => 'reconnected',
            'title' => 'The relaunch',
            'text' => 'Ms. Abanador and Ms. Mary Mia G. Villanueva revived the project with the help of the P-DAF Core Team, establishing the DWCC Psychology Society as P-DAF’s official partner organization.'],
        ['label' => '2026', 'year' => '2026', 'note' => null, 'tone' => 'green', 'state' => null,
            'title' => 'A sustainable future',
            'text' => 'Management fully transferred to the DWCC Psychology Society.'],
        ['label' => 'Partnership', 'year' => null, 'note' => 'Partnership', 'tone' => 'green', 'state' => null,
            'title' => 'COMPASS',
            'text' => 'A partnership is formed with COMPASS as the main platform for secure peer-support conversations.'],
    ],
];
