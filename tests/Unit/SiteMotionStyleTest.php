<?php

namespace Tests\Unit;

use App\Site\Sections\SectionStyle;
use PHPUnit\Framework\TestCase;

class SiteMotionStyleTest extends TestCase
{
    public function test_known_motion_is_kept_and_adds_a_body_class(): void
    {
        [$style, $errors] = (new SectionStyle)->validateSite(['motion' => 'fade-up', 'button' => 'square']);

        $this->assertSame([], $errors);
        $this->assertSame('fade-up', $style['motion']);
        $this->assertContains('sf-motion--fade-up', SectionStyle::siteAttributes($style)['classes']);
    }

    public function test_unknown_or_empty_motion_is_dropped(): void
    {
        foreach (['', 'spin', null, 3] as $value) {
            [$style] = (new SectionStyle)->validateSite(['motion' => $value, 'radius' => 4]);

            $this->assertArrayNotHasKey('motion', $style);
            $this->assertSame([], preg_grep('/^sf-motion/', SectionStyle::siteAttributes($style)['classes']));
        }
    }
}
