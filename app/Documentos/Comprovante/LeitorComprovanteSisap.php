<?php

namespace App\Documentos\Comprovante;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Lê o comprovante de agendamento eletrônico do SISAP (PDF com texto): número, chave, data do atendimento
 * e os interessados com os serviços. Devolve null quando o PDF não tem o formato esperado.
 */
class LeitorComprovanteSisap
{
    private const MESES = [
        'janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7,
        'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12,
    ];

    public static function lerArquivo(string $conteudoPdf): ?ComprovanteLido
    {
        try {
            $texto = (new Parser())->parseContent($conteudoPdf)->getText();
        } catch (Throwable) {
            return null;
        }

        return static::lerTexto($texto);
    }

    public static function lerTexto(string $texto): ?ComprovanteLido
    {
        $texto = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $texto);

        if (!str_contains(Str::upper(Str::ascii($texto)), 'COMPROVANTE DE AGENDAMENTO')) {
            return null;
        }

        preg_match('/N[º°o]\s*\n?\s*(\d{3}-\d{6}\/\d{4})/u', $texto, $numero);
        preg_match('/Chave\s*\n?\s*([A-Z0-9]{4,10})\b/u', $texto, $chave);

        // Só o trecho dos interessados: até "Prezado(a) Usuário(a)" (depois vem a lista de documentos).
        $inicio = mb_strpos($texto, 'Interessado');
        if ($inicio === false) {
            return null;
        }
        $fim = mb_strpos($texto, 'Prezado', $inicio);
        $trecho = mb_substr($texto, $inicio, $fim === false ? null : $fim - $inicio);

        $interessados = [];
        foreach (preg_split('/^\s*Interessado\s*/mu', $trecho, -1, PREG_SPLIT_NO_EMPTY) as $bloco) {
            if (!preg_match('/^(.+?)\s+-\s+([\d.\/-]{11,18})\s*\n(.*)$/su', trim($bloco), $m)) {
                continue;
            }

            $servico = preg_replace('/^\s*Servi\S*\(s\)\s*Solicitado\(s\)\s*/u', '', $m[3]);

            $interessados[] = new InteressadoLido(
                nome: Str::squish($m[1]),
                documento: preg_replace('/\D/', '', $m[2]),
                servicos: Str::squish($servico),
            );
        }

        if ($interessados === []) {
            return null;
        }

        return new ComprovanteLido(
            numero: $numero[1] ?? null,
            chave: $chave[1] ?? null,
            dataHora: static::dataHora($texto),
            interessados: $interessados,
        );
    }

    /** "Data e Hora do Atendimento Terça-feira, 15 de Dezembro de 2026 / 15:30hs". */
    private static function dataHora(string $texto): ?Carbon
    {
        $ascii = Str::lower(Str::ascii($texto));

        if (!preg_match('/data e hora do atendimento.*?(\d{1,2}) de ([a-z]+) de (\d{4})\s*(\d{1,2}):(\d{2})/s', $ascii, $m)
            || !isset(self::MESES[$m[2]])) {
            return null;
        }

        return Carbon::create((int) $m[3], self::MESES[$m[2]], (int) $m[1], (int) $m[4], (int) $m[5]);
    }

    /** Mesma comparação da extensão e das migrations: sem acentos, traços iguais, espaços simples. */
    public static function normalizar(?string $texto): string
    {
        $texto = preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', (string) $texto);

        return Str::upper(Str::squish(Str::ascii($texto)));
    }
}
