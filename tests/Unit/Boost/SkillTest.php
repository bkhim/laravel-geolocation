<?php

/**
 * Guards the Laravel Boost guideline and agent-skill files shipped with the
 * package. These files are public API for coding agents, so a broken front
 * matter or a missing reference should fail CI.
 */
function boostPath(string $path = ''): string
{
    $root = dirname(__DIR__, 3).'/resources/boost';

    return $path === '' ? $root : $root.'/'.$path;
}

it('ships a boost guideline for the package', function () {
    $file = boostPath('guidelines/geolocation.blade.php');

    expect(is_file($file))->toBeTrue();

    $contents = file_get_contents($file);

    expect($contents)
        ->toContain('bkhim/laravel-geolocation')
        ->toContain('Bkhim\\Geolocation')
        ->toContain('login_security');
});

it('ships valid agent skills with front matter and existing references', function () {
    $skillFiles = glob(boostPath('skills').'/*/SKILL.md') ?: [];

    expect($skillFiles)->not->toBeEmpty();

    foreach ($skillFiles as $file) {
        $contents = file_get_contents($file);
        $directory = basename(dirname($file));

        expect($contents)->toMatch('/^---\R/');

        preg_match('/^---\R(.*?)\R---/s', $contents, $frontMatter);
        expect($frontMatter[1] ?? '')->not->toBeEmpty();

        preg_match('/^name:\s*(.+)$/m', $frontMatter[1], $name);
        preg_match('/^description:\s*(.+)$/m', $frontMatter[1], $description);

        expect(trim($name[1] ?? ''))->toBe($directory)
            ->and(trim($description[1] ?? ''))->not->toBeEmpty();

        preg_match_all('/\]\((references\/[^)#]+)\)/', $contents, $links);

        foreach (array_unique($links[1] ?? []) as $reference) {
            expect(is_file(dirname($file).'/'.$reference))->toBeTrue();
        }
    }
});

it('does not ship instructions for another package namespace', function () {
    $files = array_merge(
        glob(boostPath('guidelines').'/*.blade.php') ?: [],
        glob(boostPath('skills').'/*/SKILL.md') ?: [],
        glob(boostPath('skills').'/*/references/*.md') ?: [],
    );

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $contents = file_get_contents($file);

        expect($contents)
            ->not->toContain('Spatie\\SuspiciousLogin')
            ->not->toContain('spatie/laravel-suspicious-login');
    }
});
