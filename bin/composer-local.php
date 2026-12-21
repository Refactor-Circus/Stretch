<?php

/**
 * Regenerates composer.local.json from composer.json for local development.
 * Every custom package with a checkout beside this one (../<Repo>, named
 * after its VCS URL) is installed from that checkout instead of GitHub.
 *
 * A linked checkout is a local git repository, not a path repository.
 * Composer clones its committed tree at the head of the branch it has
 * checked out, so the install never copies the sibling's vendor/ or
 * node_modules/, and never sees its uncommitted changes: commit there, then
 * run `composer local:update` here. The installed package is a real
 * directory, which Scramble's OpenAPI export and Pest's security preset
 * need (both resolve a symlinked package to the sibling's real path).
 *
 * Each linked package that this package or another linked one requires is
 * required here at its checkout's branch, aliased to that branch's own
 * `extra.branch-alias.dev-main` (`dev-main as 4.0.x-dev`), so the
 * constraints its dependents declare (`^4.0`) accept it.
 *
 * The optional, gitignored composer.local.overrides.json points a package
 * at another checkout, typically a job worktree of an unreleased change.
 * Keys are repository names; paths are relative to this package:
 *
 *     {
 *         "Keen": "../Keen--<job>"
 *     }
 *
 * Everything else is copied verbatim, so the manifests differ only in where
 * the custom packages come from.
 *
 * Use via the composer scripts, which point COMPOSER at the generated file:
 *
 *     composer local:install
 *     composer local:update
 *
 * composer.local.json, composer.local.lock and composer.local.overrides.json
 * are gitignored; the committed composer.json (VCS-based) is what CI
 * installs. Regenerate the local manifest rather than copy it: one written
 * before a repository joined composer.json cannot resolve the packages that
 * need it (ring-master.yml sets job worktrees up with `composer local:update`
 * for that reason).
 */
$root = dirname(__DIR__);

$manifest = json_decode((string) file_get_contents($root.'/composer.json'), flags: JSON_THROW_ON_ERROR);

$overridesFile = $root.'/composer.local.overrides.json';

/** @var array<string, string> $overrides */
$overrides = is_file($overridesFile)
    ? json_decode((string) file_get_contents($overridesFile), true, flags: JSON_THROW_ON_ERROR)
    : [];

$repositories = $manifest->repositories ?? [];

$known = [];

foreach ($repositories as $repository) {
    if (($repository->type ?? null) === 'vcs') {
        $known[] = basename($repository->url, '.git');
    }
}

foreach ($overrides as $name => $path) {
    if (! in_array($name, $known, true) || ! is_string($path)) {
        fwrite(STDERR, "composer.local.overrides.json: `{$name}` must be one of this package's VCS repositories (".implode(', ', $known).") mapped to a relative path.\n");

        exit(1);
    }
}

/**
 * Runs git in $directory, returning its trimmed output or null on failure.
 */
$git = static function (string $directory, string ...$arguments): ?string {
    $command = 'git -C '.escapeshellarg($directory).' '.implode(' ', array_map('escapeshellarg', $arguments)).' 2>/dev/null';

    exec($command, $output, $code);

    return $code === 0 ? trim(implode("\n", $output)) : null;
};

$linked = [];

foreach ($known as $name) {
    $relative = $overrides[$name] ?? '../'.$name;
    $directory = realpath($root.'/'.$relative);

    if ($directory === false || ! is_dir($directory)) {
        if (isset($overrides[$name])) {
            fwrite(STDERR, "composer.local.overrides.json: {$relative} is not a directory.\n");

            exit(1);
        }

        continue;
    }

    $branch = $git($directory, 'symbolic-ref', '--quiet', '--short', 'HEAD');
    $committed = $git($directory, 'show', 'HEAD:composer.json');

    if ($branch === null || $committed === null) {
        fwrite(STDERR, "Not linking {$relative}: it is not a git checkout on a branch with a committed composer.json.\n");

        continue;
    }

    $package = json_decode($committed, flags: JSON_THROW_ON_ERROR);
    $alias = $package->extra->{'branch-alias'}->{'dev-main'} ?? null;

    $linked[] = [
        'repository' => ['type' => 'vcs', 'url' => $directory],
        'name' => $package->name,
        'constraint' => 'dev-'.$branch.(is_string($alias) ? ' as '.$alias : ''),
        'requires' => array_keys((array) ($package->require ?? [])),
    ];
}

$needed = array_merge(
    array_keys((array) ($manifest->require ?? [])),
    array_keys((array) ($manifest->{'require-dev'} ?? [])),
    ...array_column($linked, 'requires'),
);

$manifest->repositories = [...array_column($linked, 'repository'), ...$repositories];

foreach ($linked as $link) {
    if (! in_array($link['name'], $needed, true)) {
        continue;
    }

    // A root inline alias applies wherever the package is required, so one
    // required only by another linked package is required here as well.
    $section = isset($manifest->require->{$link['name']}) ? 'require' : 'require-dev';

    $manifest->{$section} ??= new stdClass;
    $manifest->{$section}->{$link['name']} = $link['constraint'];
}

file_put_contents(
    $root.'/composer.local.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
);

echo 'Regenerated composer.local.json ('.count($linked).' linked checkouts: '.implode(', ', array_map(
    static fn (array $link): string => $link['name'].' '.$link['constraint'],
    $linked,
)).")\n";
