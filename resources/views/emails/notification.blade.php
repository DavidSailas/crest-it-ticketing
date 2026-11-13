{{--
    The one email layout every notification uses. Table-based with inline styles and bgcolor attributes so it
    looks the same in Gmail, Outlook (desktop too) and phones. Content comes from
    App\Notifications\AppNotification::brandedMail().

    Outlook desktop ignores padding on links and rounded corners, so the button is a real table cell
    (plus a VML fallback) and the status pill is a table cell as well.
--}}
@php
    $fmt = fn ($text) => preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', e((string) $text));
    $font = "'Segoe UI',Calibri,Helvetica,Arial,sans-serif";
    $brand = '#14532d';
    $green = '#1a6b3c';

    $chips = [
        'open' => ['#dbeafe', '#1d4ed8'],
        'in_progress' => ['#e0e7ff', '#4338ca'],
        'pending' => ['#ede9fe', '#6d28d9'],
        'pending_backend' => ['#ccfbf1', '#0f766e'],
        'pending_vendor' => ['#ffedd5', '#c2410c'],
        'resolved' => ['#dcfce7', '#15803d'],
        'closed' => ['#f3f4f6', '#4b5563'],
        'cancelled' => ['#f3f4f6', '#6b7280'],
    ];
    $statusKey = $ticket['statusKey'] ?? '';
    $chip = $chips[$statusKey] ?? ['#f3f4f6', '#4b5563'];

    // Progress tracker: where the ticket is on its way from "received" to "closed".
    $stages = ['Received', 'In progress', 'Resolved', 'Closed'];
    $stageIdx = match ($statusKey) {
        'open' => 0,
        'in_progress', 'pending', 'pending_backend', 'pending_vendor' => 1,
        'resolved' => 2,
        'closed' => 3,
        default => null,
    };
    $holdNote = [
        'pending' => 'On hold — waiting for your reply',
        'pending_backend' => 'On hold — IT is working on a server-side fix',
        'pending_vendor' => 'On hold — waiting for our supplier / service provider',
    ][$statusKey] ?? null;

    $btnWidth = max(190, min(340, strlen((string) ($ctaLabel ?? 'Open in the system')) * 10 + 56));
@endphp
<!DOCTYPE html>
<html lang="en" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $heading }}</title>
    <!--[if mso]>
    <xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml>
    <![endif]-->
    <style>
        @media only screen and (max-width: 620px) {
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .label-cell { display: block !important; width: 100% !important; padding-bottom: 0 !important; }
            .value-cell { display: block !important; width: 100% !important; padding-bottom: 8px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#eef1f4;font-family:{{ $font }};color:#1f2937;-webkit-text-size-adjust:100%;">
    <div style="display:none;mso-hide:all;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader ?? $heading }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef1f4" style="background-color:#eef1f4;">
        <tr>
            <td align="center" style="padding:24px 12px 32px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">

                    {{-- Brand header --}}
                    <tr>
                        <td bgcolor="{{ $brand }}" class="px" style="background-color:{{ $brand }};border-radius:12px 12px 0 0;padding:20px 32px;font-family:{{ $font }};">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="font-family:{{ $font }};font-size:18px;font-weight:700;letter-spacing:.2px;color:#ffffff;">{{ $appName }}</td>
                                    <td align="right" style="font-family:{{ $font }};font-size:12px;color:#bbf7d0;">IT Support</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    {{-- Accent strip: colour follows what the email is about (green, purple, grey…) --}}
                    <tr><td bgcolor="{{ $accent }}" height="4" style="height:4px;background-color:{{ $accent }};font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td></tr>

                    {{-- Body --}}
                    <tr>
                        <td bgcolor="#ffffff" style="background-color:#ffffff;border-left:1px solid #e5e7eb;border-right:1px solid #e5e7eb;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">

                                <tr>
                                    <td class="px" style="padding:30px 32px 6px 32px;font-family:{{ $font }};">
                                        <h1 style="margin:0 0 16px 0;font-family:{{ $font }};font-size:24px;line-height:1.3;font-weight:700;color:#111827;">{{ $heading }}</h1>

                                        @if(filled($firstName))
                                            <p style="margin:0 0 12px 0;font-family:{{ $font }};font-size:16px;line-height:24px;mso-line-height-rule:exactly;color:#374151;">Hi {{ $firstName }},</p>
                                        @endif

                                        @foreach(($paragraphs ?? []) as $paragraph)
                                            <p style="margin:0 0 14px 0;font-family:{{ $font }};font-size:16px;line-height:24px;mso-line-height-rule:exactly;color:#374151;">{!! $fmt($paragraph) !!}</p>
                                        @endforeach
                                    </td>
                                </tr>

                                {{-- Ticket card --}}
                                @if(!empty($ticket))
                                    <tr>
                                        <td class="px" style="padding:6px 32px 8px 32px;">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f8fafc" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
                                                <tr>
                                                    <td style="padding:18px 20px 4px 20px;font-family:{{ $font }};">
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                            <tr>
                                                                <td style="font-family:Consolas,Menlo,'Courier New',monospace;font-size:13px;font-weight:700;color:#475569;padding-right:10px;">{{ $ticket['number'] }}</td>
                                                                <td bgcolor="{{ $chip[0] }}" style="background-color:{{ $chip[0] }};border-radius:999px;padding:4px 12px;font-family:{{ $font }};font-size:12px;font-weight:700;color:{{ $chip[1] }};white-space:nowrap;">{{ $ticket['status'] }}</td>
                                                            </tr>
                                                        </table>
                                                        <div style="margin-top:10px;font-family:{{ $font }};font-size:18px;font-weight:700;color:#0f172a;line-height:1.4;">{{ $ticket['title'] }}</div>
                                                    </td>
                                                </tr>

                                                @if(!empty($ticket['rows']))
                                                    <tr>
                                                        <td style="padding:10px 20px 6px 20px;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #e2e8f0;">
                                                                @foreach($ticket['rows'] as $label => $value)
                                                                    <tr>
                                                                        <td class="label-cell" width="120" valign="top" style="width:120px;padding:9px 12px 9px 0;font-family:{{ $font }};font-size:13px;color:#64748b;white-space:nowrap;">{{ $label }}</td>
                                                                        <td class="value-cell" valign="top" style="padding:9px 0;font-family:{{ $font }};font-size:14px;font-weight:600;color:#0f172a;">{{ $value }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            </table>
                                                        </td>
                                                    </tr>
                                                @endif

                                                {{-- Progress tracker --}}
                                                @if($stageIdx !== null)
                                                    <tr>
                                                        <td style="padding:8px 20px 18px 20px;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                                <tr>
                                                                    @foreach($stages as $i => $stageName)
                                                                        <td width="25%" style="width:25%;padding:0 {{ $i < 3 ? '4px' : '0' }} 0 0;">
                                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                                                <tr><td height="6" bgcolor="{{ $i <= $stageIdx ? $green : '#e2e8f0' }}" style="height:6px;background-color:{{ $i <= $stageIdx ? $green : '#e2e8f0' }};border-radius:3px;font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td></tr>
                                                                            </table>
                                                                        </td>
                                                                    @endforeach
                                                                </tr>
                                                                <tr>
                                                                    @foreach($stages as $i => $stageName)
                                                                        <td style="padding:6px 0 0 0;font-family:{{ $font }};font-size:12px;{{ $i === $stageIdx ? 'font-weight:700;color:#0f172a;' : ($i < $stageIdx ? 'color:#475569;' : 'color:#94a3b8;') }}">{{ $i < $stageIdx ? '✓ ' : '' }}{{ $stageName }}</td>
                                                                    @endforeach
                                                                </tr>
                                                            </table>
                                                            @if($holdNote)
                                                                <div style="margin-top:10px;font-family:{{ $font }};font-size:12px;color:{{ $chip[1] }};">{{ $holdNote }}</div>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @else
                                                    <tr><td style="height:12px;font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td></tr>
                                                @endif
                                            </table>
                                        </td>
                                    </tr>
                                @endif

                                {{-- Details (e.g. what changed) --}}
                                @if(!empty($details))
                                    <tr>
                                        <td class="px" style="padding:12px 32px 0 32px;">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                @foreach($details as $label => $value)
                                                    <tr>
                                                        <td class="label-cell" valign="top" width="120" style="width:120px;padding:9px 14px 9px 0;font-family:{{ $font }};font-size:13px;color:#64748b;border-bottom:1px solid #f1f5f9;white-space:nowrap;">{{ $label }}</td>
                                                        <td class="value-cell" valign="top" style="padding:9px 0;font-family:{{ $font }};font-size:14px;color:#0f172a;border-bottom:1px solid #f1f5f9;">{{ $value }}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </td>
                                    </tr>
                                @endif

                                {{-- Quoted message --}}
                                @if(filled($quote ?? null))
                                    <tr>
                                        <td class="px" style="padding:14px 32px 0 32px;">
                                            @if(filled($quoteBy ?? null))
                                                <div style="margin-bottom:6px;font-family:{{ $font }};font-size:12px;font-weight:700;color:#64748b;">{{ $quoteBy }}</div>
                                            @endif
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td width="4" bgcolor="{{ $accent }}" style="width:4px;background-color:{{ $accent }};font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td>
                                                    <td bgcolor="#f8fafc" style="background-color:#f8fafc;padding:14px 16px;font-family:{{ $font }};font-size:15px;line-height:1.6;color:#334155;">{!! nl2br(e($quote)) !!}</td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                @endif

                                {{-- Button (table cell + VML so Outlook shows a real button) --}}
                                @if(filled($ctaUrl ?? null))
                                    <tr>
                                        <td class="px" style="padding:26px 32px 6px 32px;">
                                            <!--[if mso]>
                                            <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $ctaUrl }}" style="height:48px;v-text-anchor:middle;width:{{ $btnWidth }}px;" arcsize="17%" stroke="f" fillcolor="{{ $green }}">
                                                <w:anchorlock/>
                                                <center style="color:#ffffff;font-family:Segoe UI,Arial,sans-serif;font-size:16px;font-weight:bold;">{{ $ctaLabel ?? 'Open in the system' }}</center>
                                            </v:roundrect>
                                            <![endif]-->
                                            <!--[if !mso]><!-- -->
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td bgcolor="{{ $green }}" style="background-color:{{ $green }};border-radius:8px;">
                                                        <a href="{{ $ctaUrl }}" target="_blank" style="display:inline-block;padding:14px 28px;font-family:{{ $font }};font-size:16px;font-weight:700;line-height:1;color:#ffffff;text-decoration:none;border-radius:8px;">{{ $ctaLabel ?? 'Open in the system' }}</a>
                                                    </td>
                                                </tr>
                                            </table>
                                            <!--<![endif]-->
                                        </td>
                                    </tr>
                                @endif

                                @if(filled($outro ?? null))
                                    <tr>
                                        <td class="px" style="padding:16px 32px 0 32px;">
                                            <p style="margin:0;font-family:{{ $font }};font-size:14px;line-height:1.6;color:#64748b;">{!! $fmt($outro) !!}</p>
                                        </td>
                                    </tr>
                                @endif

                                <tr><td style="height:30px;font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td></tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Closing bar --}}
                    <tr>
                        <td bgcolor="#f8fafc" class="px" style="background-color:#f8fafc;border:1px solid #e5e7eb;border-radius:0 0 12px 12px;padding:16px 32px;font-family:{{ $font }};font-size:13px;line-height:1.6;color:#64748b;">
                            <strong style="color:#334155;">Need help?</strong>
                            @if(filled(config('company.team_inbox')))
                                Reply to this email to reach the IT team, or message us from the ticket page.
                            @else
                                Message the IT team from the ticket page and we'll get back to you.
                            @endif
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td align="center" style="padding:18px 8px 0 8px;font-family:{{ $font }};font-size:12px;line-height:1.6;color:#94a3b8;text-align:center;">
                            This is an automated message from {{ $appName }}.<br>
                            <a href="{{ $prefsUrl }}" style="color:#64748b;text-decoration:underline;">Choose which emails you get</a>
                            @if(filled($ctaUrl ?? null))
                                <br><span style="word-break:break-all;">Button not working? Copy this link: <a href="{{ $ctaUrl }}" style="color:#64748b;">{{ $ctaUrl }}</a></span>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
