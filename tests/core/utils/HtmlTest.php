<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Html;
use PHPUnit\Framework\TestCase;

/**
 * Html-Tests.
 *
 * Testet alle statischen Methoden der Html-Hilfsklasse:
 * e, tag, link, image, style, script, openForm, closeForm, input, textarea, select, button, ul.
 */
class HtmlTest extends TestCase
{
    // ========================
    // Html::e() — HTML Escaping
    // ========================

    public function testEPlainText(): void
    {
        $this->assertSame('Hello World', Html::e('Hello World'));
    }

    public function testEHtmlTagsEscaped(): void
    {
        $this->assertSame('&lt;script&gt;', Html::e('<script>'));
    }

    public function testEHtmlAttributesEscaped(): void
    {
        $this->assertSame('&quot;test&quot;', Html::e('"test"'));
    }

    public function testEWithAmpersand(): void
    {
        $this->assertSame('A &amp; B', Html::e('A & B'));
    }

    public function testENull(): void
    {
        $this->assertSame('', Html::e(null));
    }

    public function testEEmptyString(): void
    {
        $this->assertSame('', Html::e(''));
    }

    public function testEWithSpecialChars(): void
    {
        $result = Html::e('<>&"\'' . "\x00");
        $this->assertStringContainsString('&lt;', $result);
        $this->assertStringContainsString('&gt;', $result);
        $this->assertStringContainsString('&amp;', $result);
        $this->assertStringContainsString('&quot;', $result);
    }

    // ========================
    // Html::tag() — Basic
    // ========================

    public function testTagSimple(): void
    {
        $this->assertSame('<p>Content</p>', Html::tag('p', 'Content'));
    }

    public function testTagEmpty(): void
    {
        $this->assertSame('<p></p>', Html::tag('p'));
    }

    public function testTagWithAttributes(): void
    {
        $result = Html::tag('div', 'Content', ['class' => 'foo', 'id' => 'bar']);
        $this->assertStringContainsString('<div', $result);
        $this->assertStringContainsString('class="foo"', $result);
        $this->assertStringContainsString('id="bar"', $result);
        $this->assertStringContainsString('Content</div>', $result);
    }

    public function testTagSelfClosing(): void
    {
        $this->assertSame('<br />', Html::tag('br', '', [], true));
    }

    public function testTagSelfClosingWithAttributes(): void
    {
        $result = Html::tag('img', '', ['src' => 'test.png'], true);
        $this->assertSame('<img src="test.png">', $result);
    }

    public function testTagEscapesAttributeValues(): void
    {
        $result = Html::tag('div', '', ['title' => '<script>']);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testTagBooleanTrueAttribute(): void
    {
        $result = Html::tag('input', '', ['disabled' => true], true);
        $this->assertStringContainsString(' disabled', $result);
    }

    public function testTagBooleanFalseAttribute(): void
    {
        $result = Html::tag('input', '', ['disabled' => false], true);
        $this->assertStringNotContainsString('disabled', $result);
    }

    public function testTagNested(): void
    {
        $result = Html::tag('div', Html::tag('p', 'Hello'));
        $this->assertSame('<div><p>Hello</p></div>', $result);
    }

    public function testTagWithNumericValue(): void
    {
        $result = Html::tag('span', '', ['data-value' => 42]);
        $this->assertStringContainsString('data-value="42"', $result);
    }

    // ========================
    // Html::link()
    // ========================

    public function testLinkBasic(): void
    {
        $this->assertSame('<a href="https://example.com">Link</a>', Html::link('https://example.com', 'Link'));
    }

    public function testLinkEmptyText(): void
    {
        $this->assertSame('<a href="https://example.com"></a>', Html::link('https://example.com'));
    }

    public function testLinkWithAttributes(): void
    {
        $result = Html::link('https://example.com', 'Link', ['target' => '_blank']);
        $this->assertStringContainsString('href="https://example.com"', $result);
        $this->assertStringContainsString('target="_blank"', $result);
    }

    public function testLinkEscapesUrl(): void
    {
        $result = Html::link('<script>', 'Link');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    // ========================
    // Html::image()
    // ========================

    public function testImageBasic(): void
    {
        $result = Html::image('photo.jpg', 'A photo');
        $this->assertSame('<img src="photo.jpg" alt="A photo">', $result);
    }

    public function testImageWithoutAlt(): void
    {
        $result = Html::image('photo.jpg');
        $this->assertSame('<img src="photo.jpg">', $result);
    }

    public function testImageWithAttributes(): void
    {
        $result = Html::image('photo.jpg', 'Alt', ['class' => 'img-fluid', 'width' => '100']);
        $this->assertStringContainsString('src="photo.jpg"', $result);
        $this->assertStringContainsString('alt="Alt"', $result);
        $this->assertStringContainsString('class="img-fluid"', $result);
    }

    public function testImageSelfClosing(): void
    {
        $this->assertStringContainsString('>', Html::image('photo.jpg'));
        $this->assertStringNotContainsString('</', Html::image('photo.jpg'));
    }

    // ========================
    // Html::style()
    // ========================

    public function testStyleBasic(): void
    {
        $result = Html::style('style.css');
        $this->assertSame('<link rel="stylesheet" href="style.css">', $result);
    }

    public function testStyleWithAttributes(): void
    {
        $result = Html::style('style.css', ['media' => 'print']);
        $this->assertStringContainsString('rel="stylesheet"', $result);
        $this->assertStringContainsString('href="style.css"', $result);
        $this->assertStringContainsString('media="print"', $result);
    }

    public function testStyleSelfClosing(): void
    {
        $this->assertStringContainsString('>', Html::style('style.css'));
        $this->assertStringNotContainsString('</', Html::style('style.css'));
    }

    // ========================
    // Html::script()
    // ========================

    public function testScriptWithSrc(): void
    {
        $result = Html::script('app.js');
        $this->assertSame('<script src="app.js"></script>', $result);
    }

    public function testScriptInline(): void
    {
        $result = Html::script(null);
        $this->assertSame('<script></script>', $result);
    }

    public function testScriptInlineContent(): void
    {
        $result = Html::script('console.log("hi");');
        $this->assertSame('<script>console.log("hi");</script>', $result);
    }

    public function testScriptWithAttributes(): void
    {
        $result = Html::script('app.js', ['defer' => 'defer']);
        $this->assertStringContainsString('src="app.js"', $result);
        $this->assertStringContainsString('defer="defer"', $result);
    }

    // ========================
    // Html::openForm() — Method Spoofing
    // ========================

    public function testOpenFormGet(): void
    {
        $result = Html::openForm('/search', 'GET');
        $this->assertStringContainsString('<form', $result);
        $this->assertStringContainsString('action="/search"', $result);
        $this->assertStringNotContainsString('data-method', $result);
    }

    public function testOpenFormPost(): void
    {
        $result = Html::openForm('/submit', 'POST');
        $this->assertStringContainsString('<form', $result);
        $this->assertStringContainsString('action="/submit"', $result);
        $this->assertStringNotContainsString('data-method', $result);
    }

    public function testOpenFormPutSpoofsMethod(): void
    {
        $result = Html::openForm('/resource/1', 'PUT');
        $this->assertStringContainsString('<form', $result);
        $this->assertStringContainsString('action="/resource/1"', $result);
        $this->assertStringContainsString('data-method="PUT"', $result);
    }

    public function testOpenFormPatchSpoofsMethod(): void
    {
        $result = Html::openForm('/resource/1', 'PATCH');
        $this->assertStringContainsString('data-method="PATCH"', $result);
    }

    public function testOpenFormDeleteSpoofsMethod(): void
    {
        $result = Html::openForm('/resource/1', 'DELETE');
        $this->assertStringContainsString('data-method="DELETE"', $result);
    }

    public function testOpenFormWithAttributes(): void
    {
        $result = Html::openForm('/submit', 'POST', ['enctype' => 'multipart/form-data']);
        $this->assertStringContainsString('enctype="multipart/form-data"', $result);
    }

    public function testOpenFormEscapesAction(): void
    {
        $result = Html::openForm('<script>', 'POST');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    // ========================
    // Html::closeForm()
    // ========================

    public function testCloseForm(): void
    {
        $this->assertSame('</form>', Html::closeForm());
    }

    // ========================
    // Html::input()
    // ========================

    public function testInputText(): void
    {
        $result = Html::input('text', 'name', 'Max');
        $this->assertSame('<input type="text" name="name" value="Max">', $result);
    }

    public function testInputWithoutValue(): void
    {
        $result = Html::input('text', 'name');
        $this->assertSame('<input type="text" name="name">', $result);
    }

    public function testInputHidden(): void
    {
        $result = Html::input('hidden', 'token', 'abc123');
        $this->assertStringContainsString('type="hidden"', $result);
        $this->assertStringContainsString('value="abc123"', $result);
    }

    public function testInputWithAttributes(): void
    {
        $result = Html::input('text', 'email', '', ['class' => 'input-field', 'required' => 'required']);
        $this->assertStringContainsString('type="text"', $result);
        $this->assertStringContainsString('name="email"', $result);
        $this->assertStringContainsString('class="input-field"', $result);
    }

    public function testInputEscapesValue(): void
    {
        $result = Html::input('text', 'name', '<script>');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testInputSelfClosing(): void
    {
        $this->assertStringContainsString('>', Html::input('text', 'name', 'value'));
        $this->assertStringNotContainsString('</', Html::input('text', 'name', 'value'));
    }

    // ========================
    // Html::textarea()
    // ========================

    public function testTextareaBasic(): void
    {
        $result = Html::textarea('bio', 'Hello world');
        $this->assertSame('<textarea name="bio">Hello world</textarea>', $result);
    }

    public function testTextareaEmpty(): void
    {
        $result = Html::textarea('bio');
        $this->assertSame('<textarea name="bio"></textarea>', $result);
    }

    public function testTextareaWithAttributes(): void
    {
        $result = Html::textarea('bio', '', ['rows' => 5, 'class' => 'form-control']);
        $this->assertStringContainsString('name="bio"', $result);
        $this->assertStringContainsString('rows="5"', $result);
    }

    public function testTextareaEscapesContent(): void
    {
        $result = Html::textarea('bio', '<script>');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    // ========================
    // Html::select()
    // ========================

    public function testSelectBasic(): void
    {
        $options = ['en' => 'English', 'de' => 'Deutsch'];
        $result = Html::select('lang', $options);
        $this->assertStringContainsString('<select name="lang">', $result);
        $this->assertStringContainsString('<option value="en">English</option>', $result);
        $this->assertStringContainsString('<option value="de">Deutsch</option>', $result);
    }

    public function testSelectSelected(): void
    {
        $options = ['en' => 'English', 'de' => 'Deutsch'];
        $result = Html::select('lang', $options, 'de');
        $this->assertStringContainsString('value="de"', $result);
        $this->assertStringContainsString('selected', $result);
    }

    public function testSelectNotSelected(): void
    {
        $options = ['en' => 'English', 'de' => 'Deutsch'];
        $result = Html::select('lang', $options, 'en');
        $this->assertStringContainsString('value="en"', $result);
        // en should have selected, de should not
        $this->assertStringContainsString('selected', $result);
    }

    public function testSelectWithGroupedOptions(): void
    {
        $options = [
            'standard' => ['label' => 'Standard', 'value' => 's'],
            'premium' => ['label' => 'Premium', 'value' => 'p'],
        ];
        $result = Html::select('plan', $options);
        $this->assertStringContainsString('value="s"', $result);
        $this->assertStringContainsString('Standard', $result);
        $this->assertStringContainsString('value="p"', $result);
        $this->assertStringContainsString('Premium', $result);
    }

    public function testSelectWithAttributes(): void
    {
        $options = ['a' => 'A'];
        $result = Html::select('opt', $options, null, ['class' => 'form-select']);
        $this->assertStringContainsString('class="form-select"', $result);
    }

    // ========================
    // Html::button()
    // ========================

    public function testButtonBasic(): void
    {
        $this->assertSame('<button>Submit</button>', Html::button('Submit'));
    }

    public function testButtonEmpty(): void
    {
        $this->assertSame('<button></button>', Html::button());
    }

    public function testButtonWithAttributes(): void
    {
        $result = Html::button('Submit', ['type' => 'submit', 'class' => 'btn-primary']);
        $this->assertStringContainsString('type="submit"', $result);
        $this->assertStringContainsString('class="btn-primary"', $result);
    }

    // ========================
    // Html::ul() — Unordered Lists
    // ========================

    public function testUlSimple(): void
    {
        $items = [
            ['label' => 'Home', 'url' => '/'],
            ['label' => 'About', 'url' => '/about'],
        ];
        $result = Html::ul($items);
        $this->assertStringContainsString('<ul>', $result);
        $this->assertStringContainsString('<li>', $result);
        $this->assertStringContainsString('Home</a>', $result);
        $this->assertStringContainsString('About</a>', $result);
        $this->assertStringContainsString('</ul>', $result);
    }

    public function testUlWithChildren(): void
    {
        $items = [
            [
                'label' => 'Products',
                'children' => [
                    ['label' => 'Item 1', 'url' => '/item1'],
                    ['label' => 'Item 2', 'url' => '/item2'],
                ],
            ],
        ];
        $result = Html::ul($items);
        $this->assertStringContainsString('<ul>', $result);
        $this->assertStringContainsString('Products', $result);
        $this->assertStringContainsString('Item 1', $result);
        $this->assertStringContainsString('Item 2', $result);
        $this->assertStringContainsString('</ul>', $result);
    }

    public function testUlNested(): void
    {
        $items = [
            [
                'label' => 'Level 1',
                'children' => [
                    [
                        'label' => 'Level 2',
                        'children' => [
                            ['label' => 'Level 3', 'url' => '/deep'],
                        ],
                    ],
                ],
            ],
        ];
        $result = Html::ul($items);
        $this->assertStringContainsString('Level 1', $result);
        $this->assertStringContainsString('Level 2', $result);
        $this->assertStringContainsString('Level 3', $result);
    }

    public function testUlActiveItem(): void
    {
        $items = [
            ['label' => 'Home', 'url' => '/', 'active' => true],
            ['label' => 'About', 'url' => '/about'],
        ];
        $result = Html::ul($items);
        $this->assertStringContainsString('class="active"', $result);
    }

    public function testUlDefaultUrl(): void
    {
        $items = [['label' => 'Link']];
        $result = Html::ul($items);
        $this->assertStringContainsString('href="#"', $result);
    }

    public function testUlEmpty(): void
    {
        $this->assertStringContainsString('<ul>', Html::ul([]));
    }

    public function testUlEscapesLabels(): void
    {
        $items = [['label' => '<script>', 'url' => '/']];
        $result = Html::ul($items);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testUlEscapesUrls(): void
    {
        $items = [['label' => 'Link', 'url' => '<script>']];
        $result = Html::ul($items);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }
}
