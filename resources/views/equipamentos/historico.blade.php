@extends('layouts.app')
@section('title', 'Histórico do eixo — SGR-M')
@section('content')
<main class="container"><section class="card">
    <p class="breadcrumb">
        <a href="{{ route('equipamentos.hierarquica', ['frota_id' => $eixo->carro->trem->frota_id, 'trem_id' => $eixo->carro->trem_id, 'carro_id' => $eixo->carro_id]) }}">‹ Consulta hierárquica</a>
        / Frota {{ $eixo->carro->trem->frota->codigo }} / Trem {{ $eixo->carro->trem->codigo }} / Carro {{ $eixo->carro->codigo }} / <strong>Eixo {{ $eixo->numero }}</strong>
    </p>
    <h1 class="page-title">Histórico de equipamentos do eixo</h1>
    {{-- As instalações nunca são apagadas na substituição. Data de retirada nula indica vínculo ativo. --}}
    @foreach(['Rodeiros' => $rodeiros, 'Motores' => $motores] as $tipo => $registros)
        <h2 class="form-section-title" style="margin-top:24px">{{ $tipo }}</h2>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Série</th><th>Instalação</th><th>Retirada</th><th>Motivo</th><th>Situação do vínculo</th></tr></thead>
                <tbody>
                    @forelse($registros as $registro)
                    <tr>
                        <td class="mono">{{ $tipo === 'Rodeiros' ? $registro->rodeiro->numero_serie : $registro->motor->numero_serie }}</td>
                        <td>{{ $registro->data_instalacao->format('d/m/Y') }}</td>
                        <td>{{ $registro->data_retirada?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $registro->motivo_retirada ?? '—' }}</td>
                        <td><span class="badge {{ $registro->data_retirada === null ? 'badge-green' : 'badge-gray' }}">{{ $registro->data_retirada === null ? 'Instalação ativa' : 'Retirado' }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="empty">Nenhuma instalação registrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
    <div class="form-actions" style="margin-top:20px">
        <a class="btn btn-secondary" href="{{ route('equipamentos.hierarquica', ['frota_id' => $eixo->carro->trem->frota_id, 'trem_id' => $eixo->carro->trem_id, 'carro_id' => $eixo->carro_id]) }}">‹ Voltar à consulta hierárquica</a>
    </div>
</section></main>
@endsection
