<?php
declare(strict_types=1);

function i18n_languages(): array
{
    return ['zh-CN' => '简体中文', 'en-US' => 'English'];
}

function i18n_init(PDO $pdo): void
{
    $lang = trim(Settings::get($pdo, 'language'));
    if (!isset(i18n_languages()[$lang])) {
        $lang = 'zh-CN';
    }
    $file = dirname(__DIR__) . '/lang/' . $lang . '.php';
    $data = is_file($file) ? require $file : ['name' => $lang, 'messages' => []];
    $GLOBALS['QSL_LANG'] = $lang;
    $GLOBALS['QSL_I18N'] = is_array($data['messages'] ?? null) ? $data['messages'] : [];
}

function current_language(): string
{
    return (string) ($GLOBALS['QSL_LANG'] ?? 'zh-CN');
}

function t(string $source): string
{
    $messages = $GLOBALS['QSL_I18N'] ?? [];
    return (string) ($messages[$source] ?? $source);
}

function i18n_messages(): array
{
    return is_array($GLOBALS['QSL_I18N'] ?? null) ? $GLOBALS['QSL_I18N'] : [];
}
