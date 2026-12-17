<?php

namespace App\Http\Controllers;

use App\Models\Documento;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoController extends Controller
{
    /** Abre o arquivo no navegador. O disco é privado: só chega aqui quem está logado no painel. */
    public function arquivo(Documento $documento): StreamedResponse
    {
        $disco = Storage::disk(Documento::DISCO);

        abort_unless($disco->exists($documento->arquivo), 404, 'Arquivo não encontrado.');

        $nome = $documento->nome_original ?: basename($documento->arquivo);

        return $disco->response($documento->arquivo, $nome, [], 'inline');
    }
}
