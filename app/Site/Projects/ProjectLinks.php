<?php

declare(strict_types=1);

namespace App\Site\Projects;

use App\Site\Leads\LeadForm;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionView;

/**
 * Where a project's own page (/work/{slug}) leads: back to the list it came from, and on to the
 * site's form with the project's title in it (?about=…). Both are found in the pages' sections, so
 * a trainer's programs, a teacher's courses and an architect's case studies each keep the words the
 * owner chose, and no button points at a section the site does not have.
 */
final class ProjectLinks
{
    /**
     * @param  list<array{id: int, sections: array<int, array>}>  $pages  pages visitors can open, home first
     * @return array{list: ?string, heading: string, cue: string, ask: ?string}
     */
    public static function for(RenderContext $ctx, array $pages, string $title): array
    {
        $list = $ask = $cue = null;
        $heading = '';
        $listScore = $askScore = 0;
        foreach ($pages as $page) {
            $link = ['kind' => 'page', 'page' => $page['id']];
            foreach ($page['sections'] as $section) {
                $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
                if (($section['hidden'] ?? false) || ($ctx->href($link)) === null) {
                    continue;
                }
                $at = '#'.SectionView::anchor($section, $settings);
                if (($section['type'] ?? '') === 'projects') {
                    // The fullest list wins: a page of all programs over the three on the home page.
                    $score = max(1, (int) ($settings['limit'] ?? 6));
                    if ($score > $listScore) {
                        [$list, $listScore] = [$ctx->href($link).$at, $score];
                        $heading = trim((string) ($settings['heading'] ?? ''));
                        $cue = trim((string) ($settings['cue_label'] ?? ''));
                    }
                }
                if (($section['type'] ?? '') === 'contact' && ($settings['form'] ?? false)) {
                    // A form that lists this very project is better than the first form on the site.
                    $choices = [...LeadForm::choicesFrom($settings['form_choices'] ?? ''), ...LeadForm::choicesFrom($settings['form_choices2'] ?? '')];
                    $score = LeadForm::pick($title, $choices) !== null ? 2 : 1;
                    if ($score > $askScore) {
                        [$ask, $askScore] = [$ctx->hrefAbout($link, $title).$at, $score];
                    }
                }
            }
        }

        return ['list' => $list, 'heading' => $heading, 'cue' => (string) $cue, 'ask' => $ask];
    }
}
