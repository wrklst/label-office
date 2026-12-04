<?php

namespace App\Support;

use App\Models\Label;

/**
 * The example privacy policy for a label's public pages that ships with
 * the application. Like the example agreements it is an illustration,
 * not a legal document: it is never shown to a visitor as it is. A label
 * can only copy it into its own policy, complete it and answer for it.
 */
class PrivacyPolicyExample
{
    /**
     * What the example is shown with.
     */
    public const string NOTICE = 'Example only, not legal advice and without any warranty. It was not written or reviewed by a lawyer and may be wrong, incomplete or not enough for what the law asks of you. It is drafted with the GDPR and a label in Germany in mind, and it only describes what a link page of this application does: what your server, your hosting provider and anything you changed do with data is for you to find out and add. Do not publish it before a qualified lawyer has reviewed and adapted it for you.';

    /**
     * What marks a part of the example the label still has to write. A
     * policy that holds one is not saved, so no page shows a half-written one.
     */
    public const string UNFINISHED = '[[';

    /**
     * The example with what the label has said about itself filled in.
     */
    public static function for(Label $label): string
    {
        // The file opens with the notice as a comment.
        $text = trim((string) preg_replace('/^<!--.*?-->/s', '', (string) file_get_contents(resource_path('privacy-policy-example.md'))));

        return strtr($text, array_filter([
            '[[Name of the label]]' => $label->legal_name ?? $label->name,
            '[[Address of the label]]' => $label->legal_address,
            '[[Email address]]' => $label->contact_email,
        ]));
    }
}
