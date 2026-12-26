<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#d96b4c]">SU+ Gestión Empresarial / Finanzas</p>
                <h2 class="mt-1 text-2xl font-black text-[#192522]">Reportes</h2>
            </div>
            <a href="{{ route('dashboard') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">Volver al tablero</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @if ($errors->any())
                <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif
            <section class="rounded-lg bg-[#227c70] px-6 py-7 text-white sm:px-8">
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#b8e3d7]">Centro de informes</p>
                <h1 class="mt-2 text-3xl font-black">Consulta financiera</h1>
            </section>

            @if (isset($reportDefinitions))
                <section class="mt-6" aria-labelledby="financial-reports-heading">
                    <h2 id="financial-reports-heading" class="text-sm font-black text-[#192522]">Informes financieros</h2>
                    <div class="mt-3 grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($reportDefinitions as $key => $definition)
                            <a href="{{ route('reports.financial.show', $key) }}" class="rounded-lg border border-[#d7dfd8] bg-white p-4 text-sm transition hover:border-[#227c70] hover:shadow-sm">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-[#d96b4c]">{{ $definition['group'] }}</span>
                                <h3 class="mt-2 font-black text-[#192522]">{{ $definition['label'] }}</h3>
                                <p class="mt-1 text-xs leading-5 text-[#71807a]">{{ $definition['description'] }}</p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <nav aria-label="Submódulos de reportes" class="mt-6 grid gap-3 md:grid-cols-3">
                <a href="{{ route('reports.cash-bank') }}" class="group flex min-h-44 flex-col rounded-lg border border-[#d7dfd8] bg-white p-5 transition hover:border-[#227c70] hover:shadow-md">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#d96b4c]">Tesorería</span>
                    <h2 class="mt-3 text-xl font-black text-[#192522]">Caja / Bancos</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Consulta saldos por cuenta de efectivo y bancos.</p>
                    <span class="mt-auto pt-4 text-sm font-bold text-[#227c70]">Abrir módulo →</span>
                </a>
                <a href="{{ route('reports.certificates') }}" class="group flex min-h-44 flex-col rounded-lg border border-[#d7dfd8] bg-white p-5 transition hover:border-[#227c70] hover:shadow-md">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#d96b4c]">Retenciones</span>
                    <h2 class="mt-3 text-xl font-black text-[#192522]">Certificados</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Envía resúmenes de retenciones y solicita certificados a terceros.</p>
                    <span class="mt-auto pt-4 text-sm font-bold text-[#227c70]">Abrir módulo →</span>
                </a>
                <a href="{{ route('reports.list') }}" class="group flex min-h-44 flex-col rounded-lg border border-[#d7dfd8] bg-white p-5 transition hover:border-[#227c70] hover:shadow-md">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#d96b4c]">Consultas</span>
                    <h2 class="mt-3 text-xl font-black text-[#192522]">Listado de reportes</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Abre reportes contables, de impuestos y operaciones.</p>
                    <span class="mt-auto pt-4 text-sm font-bold text-[#227c70]">Ver reportes →</span>
                </a>
            </nav>
        </div>
    </main>
</x-app-layout>