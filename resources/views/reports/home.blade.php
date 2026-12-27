<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">SU+ Gestión Empresarial / Finanzas</p>
                <h2 class="mt-1 text-2xl font-black tracking-tight text-[#192522]">Reportes financieros</h2>
            </div>
            <a href="{{ route('dashboard') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">Volver al tablero</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-10 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @if ($errors->any())
                <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif
            <section class="rounded-lg bg-[#227c70] px-6 py-8 text-white sm:px-10">
                <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#b8e3d7]">Centro de informes</p>
                <h1 class="mt-3 text-3xl font-black">¿Qué informe necesitas?</h1>
            </section>

            <div class="mt-8 grid grid-cols-1 gap-5 md:grid-cols-3">
                <a href="{{ route('reports.auxiliary') }}" class="flex min-h-56 flex-col rounded-lg border border-[#d7dfd8] bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:border-[#227c70]">
                    <span class="text-2xl" aria-hidden="true">▤</span>
                    <h2 class="mt-5 text-xl font-black text-[#192522]">Reportes auxiliares</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Movimientos PUC, terceros, ventas, compras, nómina y costos por fechas.</p>
                    <span class="mt-auto pt-5 text-sm font-bold text-[#227c70]">Abrir reportes auxiliares →</span>
                </a>

                <a href="{{ route('reports.cash-bank') }}" class="flex min-h-56 flex-col rounded-lg border border-[#d7dfd8] bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:border-[#227c70]">
                    <span class="text-2xl" aria-hidden="true">▦</span>
                    <h2 class="mt-5 text-xl font-black text-[#192522]">Caja / Bancos</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Consulta las cuentas guardadas y el detalle de cada movimiento por fechas.</p>
                    <span class="mt-auto pt-5 text-sm font-bold text-[#227c70]">Abrir caja y bancos →</span>
                </a>

                <a href="{{ route('reports.certificates') }}" class="flex min-h-56 flex-col rounded-lg border border-[#eadbd4] bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:border-[#d96b4c]">
                    <span class="text-2xl" aria-hidden="true">▧</span>
                    <h2 class="mt-5 text-xl font-black text-[#192522]">Certificados de retención</h2>
                    <p class="mt-2 text-sm leading-6 text-[#71807a]">Solicita a proveedores o envía certificados a clientes por correo.</p>
                    <span class="mt-auto pt-5 text-sm font-bold text-[#b65338]">Abrir certificados →</span>
                </a>
            </div>
        </div>
    </main>
</x-app-layout>
