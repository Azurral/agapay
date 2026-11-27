{{-- Government header on every printed document (Canva "ALL": documents carry the government header). Inline styles:
     DomPDF documents do not load the app's CSS. The AGAPAY logo stands in for the seal; no official seal is drawn. --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 6px;">
    <tr>
        <td style="width: 56px; vertical-align: middle;">
            <img src="{{ public_path('images/logo.png') }}" alt="" style="width: 44px; height: 44px;">
        </td>
        <td style="text-align: center; vertical-align: middle; line-height: 1.35; font-family: 'DejaVu Sans', sans-serif;">
            <div style="font-size: 9px;">Republic of the Philippines</div>
            <div style="font-size: 9px;">Province of Mountain Province</div>
            <div style="font-size: 9px;">Municipality of Bontoc</div>
            <div style="font-size: 11px; font-weight: bold;">OFFICE OF THE MUNICIPAL AGRICULTURIST</div>
        </td>
        <td style="width: 56px;"></td>
    </tr>
</table>
<div style="border-top: 1.5px solid #111; margin-bottom: 8px;"></div>
