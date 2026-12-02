{{-- Project Dial-a-Friend history, as written by P-DAF. Shown on the landing page (About P-DAF)
     and on the signed-in Seeker's About P-DAF page, so both always match. --}}
@php
    $pdafHistory = [
        ['November 28, 2021', 'The program begins', 'The DWCC School of Liberal Arts and School of Criminal Justice (SLA-SCJ) Department Officers launch Project Dial-a-Friend (P-DAF) under Ms. Rain Rhymes F. Abanador to provide emotional support during pandemic isolation.'],
        ['2022', 'Growing impact', 'P-DAF expands to serve local and international help seekers, with volunteers from outside DWCC also volunteering for P-DAF during the pandemic. Throughout these operations, the official Facebook page serves as the primary communication channel for seekers.'],
        ['2023', 'Operational hiatus', 'Following a handover to new student officers, resource limitations and sustainability challenges lead to a year-long operational pause.'],
        ['2025', 'The relaunch', 'Ms. Abanador and Ms. Mary Mia G. Villanueva revived the project with the help of the P-DAF Core Team, establishing the DWCC Psychology Society as P-DAF’s official partner organization.'],
        ['2026', 'A sustainable future', 'Management fully transferred to the DWCC Psychology Society.'],
        ['Partnership', 'COMPASS','A partnership is formed with COMPASS as the main platform for secure peer-support conversations.'],
    ];
@endphp
<ol class="{{ $class ?? 'pdaf-history' }}">
    @foreach($pdafHistory as [$when, $title, $text])
        <li><b>{{ $when }}</b><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
    @endforeach
</ol>
