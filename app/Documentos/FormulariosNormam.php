<?php

namespace App\Documentos;

use App\Anexos\Contracts\AnexoInterface;

/**
 * Formulários da NORMAM que o sistema gera (classes de app/Anexos).
 */
class FormulariosNormam
{
    /** @return array<class-string<AnexoInterface>, string> classe => título */
    public static function opcoes(): array
    {
        return collect(glob(app_path('Anexos/*.php')))
            ->map(fn(string $arquivo) => 'App\\Anexos\\' . pathinfo($arquivo, PATHINFO_FILENAME))
            ->filter(fn(string $classe) => static::existe($classe))
            ->mapWithKeys(fn(string $classe) => [$classe => (new $classe())->getTitulo()])
            ->sort()
            ->all();
    }

    public static function existe(?string $classe): bool
    {
        return $classe && class_exists($classe) && is_subclass_of($classe, AnexoInterface::class);
    }

    public static function titulo(?string $classe): ?string
    {
        return static::existe($classe) ? (new $classe())->getTitulo() : null;
    }
}
