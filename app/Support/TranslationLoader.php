<?php

namespace App\Support;

use Illuminate\Contracts\Translation\Loader;

/** Reads lang/*.json as usual, then lays the super admin's edits on top (TranslationOverrides). */
class TranslationLoader implements Loader
{
    public function __construct(private Loader $files) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        return $group === '*' && $namespace === '*' ? array_merge($lines, TranslationOverrides::for($locale)) : $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
