<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Attendance sheet') }} - {{ $event->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; }
        .bar { margin-bottom: 16px; }
        .bar button { padding: 6px 14px; font-size: 13px; cursor: pointer; }
        h1 { margin: 0 0 2px; font-size: 16px; text-align: center; letter-spacing: 0.05em; }
        h2 { margin: 0 0 4px; font-size: 14px; text-align: center; }
        .meta { margin: 0 0 14px; text-align: center; color: #333; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #555; padding: 6px 8px; vertical-align: middle; }
        th { background: #fff; text-align: center; font-size: 10.5px; }
        .hd { text-align: center; line-height: 1.35; margin-bottom: 8px; }
        .hd b { display: block; }
        .info td { border: 1px solid #555; padding: 5px 8px; }
        .chk { width: 54px; text-align: center; }
        .foot { margin-top: 10px; font-size: 10px; color: #444; }
        @page { size: A4 landscape; margin: 10mm; }
        td.no { width: 32px; text-align: center; }
        td.sign { width: 150px; }
        td.sex { width: 40px; text-align: center; }
        .sum { margin-top: 14px; display: flex; gap: 24px; flex-wrap: wrap; }
        .sum b { font-weight: 700; }
        @media print { .bar { display: none; } body { padding: 0; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="window.print()">{{ __('Print') }}</button></div>

    <div class="hd">
        Republic of the Philippines<b>OFFICE OF THE PRESIDENT</b><b>NATIONAL IRRIGATION ADMINISTRATION</b>
        Albay-Catanduanes Irrigation Management Office
        <h1 style="margin-top:8px">ATTENDANCE SHEET (internal)</h1>
    </div>

    <table class="info" style="margin-bottom:6px">
        <tr><td colspan="2"><b>Type of Meeting:</b> {{ $typeLabel }} - {{ $event->title }}</td></tr>
        <tr><td><b>Venue:</b> {{ $event->venue }}</td><td><b>Date and Time:</b> {{ $when }}</td></tr>
    </table>

    <table>
        <thead>
            <tr>
                <th rowspan="2">Name</th>
                <th rowspan="2">Designation/Office/Agency</th>
                <th rowspan="2">Contact Information<br>(Contact No./Email Address)</th>
                <th colspan="2">Sex<br><small>Check appropriate box</small></th>
                <th rowspan="2" class="chk">Senior Citizen (SC)</th>
                <th rowspan="2" class="chk">Persons with Disability (PWD)</th>
                <th rowspan="2" class="chk">Indigenous People (IP)</th>
                <th rowspan="2">If IP, indicate name of tribe</th>
                <th rowspan="2" style="width:130px">Signature</th>
            </tr>
            <tr><th class="chk">M</th><th class="chk">F</th></tr>
        </thead>
        <tbody>
            @php $box = fn ($on) => $on ? '&#10003;' : ''; @endphp
            @foreach ($rows as $a)
                <tr style="height:28px">
                    <td>{{ $a->name }}</td>
                    <td>{{ trim(($a->position ? $a->position.' / ' : '').($a->iaProfile?->ia_name ?: $a->organization), ' /') }}</td>
                    <td>{{ $a->contact_number }}</td>
                    <td class="chk">{!! $box($a->sex === 'M') !!}</td>
                    <td class="chk">{!! $box($a->sex === 'F') !!}</td>
                    <td class="chk">{!! $box($a->is_senior) !!}</td>
                    <td class="chk">{!! $box($a->is_pwd) !!}</td>
                    <td class="chk">{!! $box($a->is_ip) !!}</td>
                    <td>{{ $a->ip_tribe }}</td>
                    <td class="sign"></td>
                </tr>
            @endforeach
            @for ($b = 0; $b < max(5, 10 - $rows->count()); $b++)
                <tr style="height:28px"><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>
    <div class="foot">NIA-AFS-ADM-PPD-INT-Form38 Rev.00</div>
</body>
</html>
