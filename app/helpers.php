<?php

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Carbon;

if (! function_exists('rupiah')) {
    function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}

if (! function_exists('label_in_sentence')) {
    /**
     * A label for the middle of a sentence: "Down payment" becomes "down payment", but the Indonesian "DP" stays "DP".
     */
    function label_in_sentence(string $label): string
    {
        return mb_strtoupper($label) === $label ? $label : mb_strtolower($label);
    }
}

if (! function_exists('datetime_wib')) {
    /**
     * Converts first, so a UTC time prints the WIB clock time.
     */
    function datetime_wib(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->setTimezone(config('app.timezone'))->translatedFormat('j M Y, H:i').' WIB';
    }
}

if (! function_exists('whatsapp_number')) {
    /**
     * WhatsApp numbers are saved as 628…, the format wa.me links need. Buyers also type them as
     * 0812…, 812…, +62 812…, and +62 0812…. After a plus comes a country code, so +81 90… (Japan) is not 0819….
     */
    function whatsapp_number(string $input): string
    {
        $digits = preg_replace('/\D/', '', $input);

        return preg_replace(str_contains($input, '+') ? '/^(?:62)?0/' : '/^(?:(?:62)?0|(?=8))/', '62', $digits);
    }
}

if (! function_exists('qr_svg')) {
    /**
     * The QR code of a text or link as an SVG file.
     */
    function qr_svg(string $text, int $size = 512): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd)))->writeString($text);
    }
}

if (! function_exists('qr_png')) {
    /**
     * The QR code of a link as a PNG image, large enough to print.
     */
    function qr_png(string $text, int $size = 1024): string
    {
        return (new Writer(new GDLibRenderer($size)))->writeString($text);
    }
}
