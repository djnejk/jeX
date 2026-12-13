<?php
declare(strict_types=1);
namespace Tests;

use App\Notes\NoteFormatting;
use PHPUnit\Framework\TestCase;

final class NoteFormattingTest extends TestCase
{
    public function testFormattingKeepsSupportedTagsAndDiscardsActiveMarkup(): void
    {
        $markup = '<h2 style="color:red">Příliš</h2><p><strong onclick="bad()">tučně</strong> &lt;obrázek&gt;</p>'
            .'<svg onload="bad()"><circle></circle></svg><img src="a" onerror="bad()">'
            .'<a href="javascript:bad()">odkaz</a><script>bad()</script>';
        self::assertSame('<h2>Příliš</h2><p><strong>tučně</strong> &lt;obrázek&gt;</p>odkaz',NoteFormatting::clean($markup));
        self::assertNull(NoteFormatting::clean(null));
    }
}
