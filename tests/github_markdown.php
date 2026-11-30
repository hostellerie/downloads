<?php
require_once dirname(__DIR__) . '/include/github_markdown.php';
$source = "# Release\n\n**Important** *update*\n- first item\n- second item\n\n[More](https://github.com/Geeklog-Plugins/downloads)\n\n```php\n<script>alert(1)</script>\n```";
$html = DLM_renderGithubMarkdown($source);
$expect = array('<h2>Release</h2>', '<strong>Important</strong>', '<em>update</em>',
    '<ul>', '<li>first item</li>', 'href="https://github.com/Geeklog-Plugins/downloads"',
    '&lt;script&gt;', '<pre><code>');
foreach ($expect as $text) {
    if (strpos($html, $text) === false) {
        fwrite(STDERR, "Missing expected Markdown output: " . $text . "\n");
        exit(1);
    }
}
if (strpos($html, '<script>') !== false || strpos(DLM_renderGithubMarkdown('[x](javascript:alert(1))'), 'href=') !== false) {
    fwrite(STDERR, "Unsafe Markdown HTML generated\n");
    exit(1);
}
if (DLM_renderGithubMarkdown('') !== '' || DLM_renderGithubMarkdown(" \n") !== '') {
    fwrite(STDERR, "Empty Markdown must not generate a more-details link\n");
    exit(1);
}
// Guard rendering routing as well as the restricted Markdown parser.
$root = dirname(__DIR__);
$public = file_get_contents($root . '/public_html/index.php');
$editor = file_get_contents($root . '/include/download.class.php');
$checks = array(
    array($public, '$A[\'postmode\'] === \'plaintext\' && !empty($A[\'lid\'])', 'Public Markdown is limited to legacy plaintext'),
    array($editor, '!$this->_retry && $this->_postmode === \'plaintext\'', 'Legacy conversion only on initial editor load'),
    array($editor, '$this->_postmode = ($_CONF[\'advanced_editor\'] && $_USER[\'advanced_editor\']) ? \'adveditor\' : \'html\';', 'Native editor mode selected for converted HTML'),
    array($editor, '$this->_postmode === \'plaintext\' && !empty($this->_lid)', 'Preview retains legacy plaintext routing'),
    array($editor, 'GLText::applyHTMLFilter(', 'Native HTML filtering retained')
);
foreach ($checks as $check) {
    if (strpos($check[0], $check[1]) === false) {
        fwrite(STDERR, "Missing rendering contract: " . $check[2] . "\n");
        exit(1);
    }
}
echo "GitHub Markdown rendering and routing checks passed\n";
