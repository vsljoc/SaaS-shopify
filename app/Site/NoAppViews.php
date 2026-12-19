<?php

declare(strict_types=1);

namespace App\Site;

/**
 * Rule for every template (design/notes/TEMPLATES.md, section 7): a template never shows an "app
 * view". That means no app banner section, no App Store or Google Play buttons or links, and no
 * words that send visitors to a mobile app. Checked when a pack is imported, when a template is
 * released from the console, and by TemplateRulesTest for every template in the repo.
 *
 * It is a rule for templates only: an owner who has an app can still add the app banner or the
 * footer's app buttons to their own site in the editor.
 */
final class NoAppViews
{
    private const STORES = '~(?:apps\.apple\.com|itunes\.apple\.com|apple\.com/(?:[\w-]+/)?app-store|play\.google\.com)~i';

    private const WORDS = '~\b(?:app[\s-]store|google play|play store|mobile app|app[\s-]only|(?:get|download|open|install) (?:the|our) app|(?:in|on|with) (?:the|our) app|(?:the|our) app (?:has|helps))\b~i';

    /** The first app view in a preset document as "where: what", or null when there is none. */
    public static function find(array $preset): ?string
    {
        // Picture rows hold file names and alt text, not page content.
        return self::walk(array_diff_key($preset, ['assets' => true]), '');
    }

    private static function walk(array $value, string $path): ?string
    {
        if (($value['type'] ?? null) === 'app-banner') {
            return ltrim($path, '.').': an app banner section';
        }
        foreach ($value as $key => $item) {
            $at = $path.'.'.$key;
            if (is_array($item)) {
                if (in_array($key, ['app_ios', 'app_android'], true) && ($item['kind'] ?? 'none') !== 'none') {
                    return ltrim($at, '.').': an app store button';
                }
                if (($found = self::walk($item, $at)) !== null) {
                    return $found;
                }
            } elseif (is_string($item) && (preg_match(self::STORES, $item) === 1 || preg_match(self::WORDS, $item, $match) === 1)) {
                return ltrim($at, '.').': "'.mb_strimwidth(strip_tags($item), 0, 80, '…').'"';
            }
        }

        return null;
    }
}
