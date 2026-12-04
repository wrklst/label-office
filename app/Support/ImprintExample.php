<?php

namespace App\Support;

use App\Models\Label;

/**
 * The example imprint for a label's public pages that ships with the
 * application. Like the example privacy policy it is an illustration,
 * not a legal document: it is never shown to a visitor as it is. A label
 * can only copy it into its own imprint, complete it and answer for it.
 */
class ImprintExample
{
    /**
     * What the example is shown with.
     */
    public const string NOTICE = 'Example only, not legal advice and without any warranty. It was not written or reviewed by a lawyer and may be wrong, incomplete or not enough for what the law asks of you. It is drafted with a label in Germany in mind: whether you need an imprint and what it has to say depends on where you are, what kind of business you are and what you do. Do not publish it before a qualified lawyer has reviewed and adapted it for you.';

    /**
     * The example with what the label has said about itself filled in.
     */
    public static function for(Label $label): string
    {
        // The file opens with the notice as a comment.
        $text = trim((string) preg_replace('/^<!--.*?-->/s', '', (string) file_get_contents(resource_path('imprint-example.md'))));

        return strtr($text, array_filter([
            '[[Name of the label]]' => $label->legal_name ?? $label->name,
            '[[Address of the label]]' => $label->legal_address,
            '[[Email address]]' => $label->contact_email,
            '[[Register and number]]' => $label->legal_register,
        ]));
    }
}
