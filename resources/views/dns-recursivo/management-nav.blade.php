<nav class="dns-management-nav" aria-label="Servidor DNS">
    @foreach (['manage' => 'Gerenciar instalação', 'edit' => 'Acesso SSH', 'history' => 'Histórico'] as $page => $label)
        <a class="button button-secondary" href="{{ route('dns-recursivo.'.$page, $server) }}"
            @if (request()->routeIs('dns-recursivo.'.$page)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
