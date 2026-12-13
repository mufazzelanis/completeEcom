<?php

namespace Tests\Unit;

use App\Support\RichContent;
use Tests\TestCase;

class RichContentTest extends TestCase
{
    public function test_html_pasted_as_text_becomes_real_html(): void
    {
        // what the editor stored for the live Terms page: every typed line in its own <div>
        $stored = '<div>&lt;h2&gt;Terms &amp;amp; Conditions&lt;/h2&gt;</div>'
            . '<div>&lt;ul&gt;</div><div>&lt;li&gt;One&lt;/li&gt;</div><div>&lt;li&gt;Two&lt;/li&gt;</div><div>&lt;/ul&gt;</div>'
            . '<div><br></div><div>&lt;p&gt;See <a href="/pages/return-policy">Return Policy</a>.&lt;/p&gt;</div>';

        $html = RichContent::clean($stored);

        $this->assertStringContainsString('<h2>Terms &amp; Conditions</h2>', $html);
        $this->assertSame(2, substr_count($html, '<li>'));
        $this->assertStringContainsString('<a href="/pages/return-policy">Return Policy</a>', $html);
        $this->assertStringNotContainsString('&lt;', $html);
    }

    public function test_unescaped_markup_is_still_sanitized(): void
    {
        $html = RichContent::clean('&lt;p&gt;hi&lt;/p&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;img src="x.png" onerror="alert(1)"&gt;');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
    }

    public function test_a_single_mention_of_a_tag_stays_text(): void
    {
        $this->assertStringContainsString('&lt;p&gt; tag', RichContent::clean('<p>Use the &lt;p&gt; tag.</p>'));
    }

    public function test_copied_page_colours_are_dropped_from_paragraphs_but_span_colours_stay(): void
    {
        $html = RichContent::clean('<p style="color:rgba(255,255,255,0.8);font-family:Arial;font-size:13px;background-color:rgb(16,28,44);text-align:center;">'
            . '<strong>Privacy</strong> <span style="color:#e11d48;">note</span></p>');

        $this->assertStringNotContainsString('background-color', $html);
        $this->assertStringNotContainsString('rgba(255', $html);
        $this->assertStringContainsString('text-align:center', $html);
        $this->assertStringContainsString('<span style="color:#e11d48;">note</span>', $html);
    }
}
