{{-- Seletores de frota, trem e carro em cascata (ver script em layouts.app).
     Parâmetros: $frotas, $trens (com frota e carros), $filtros e,
     opcionalmente, $prefixo para nomes de campos (ex.: "p_"). --}}
@php $px = $prefixo ?? ''; @endphp
<div class="form-group">
    <label class="form-label" for="{{ $px }}frota">Frota</label>
    <select class="form-control" id="{{ $px }}frota" name="{{ $px }}frota" data-nivel="frota">
        <option value="">Todas</option>
        @foreach($frotas as $f)
            <option value="{{ $f->codigo }}" @selected(($filtros[$px.'frota'] ?? '') === $f->codigo)>Frota {{ $f->codigo }}</option>
        @endforeach
    </select>
</div>
<div class="form-group">
    <label class="form-label" for="{{ $px }}trem">Trem</label>
    <select class="form-control" id="{{ $px }}trem" name="{{ $px }}trem" data-nivel="trem">
        <option value="">Todos</option>
        @foreach($trens as $t)
            <option value="{{ $t->codigo }}" data-frota="{{ $t->frota->codigo }}" @selected(($filtros[$px.'trem'] ?? '') === $t->codigo)>{{ $t->codigo }}</option>
        @endforeach
    </select>
</div>
<div class="form-group">
    <label class="form-label" for="{{ $px }}carro">Carro</label>
    <select class="form-control" id="{{ $px }}carro" name="{{ $px }}carro" data-nivel="carro">
        <option value="">Todos</option>
        @foreach($trens as $t)
            @foreach($t->carros as $c)
                <option value="{{ $c->codigo }}" data-trem="{{ $t->codigo }}" data-frota="{{ $t->frota->codigo }}" @selected(($filtros[$px.'carro'] ?? '') === $c->codigo)>{{ $c->codigo }}</option>
            @endforeach
        @endforeach
    </select>
</div>
