<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.25em] text-[#d96b4c]">SU+ GESTION EMPRESARIAL / Personas</p>
                <h2 class="mt-1 text-2xl font-black tracking-tight text-[#192522]">Nómina</h2>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('dashboard') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70]">⌂ Tablero</a>
                <a href="{{ route('third-parties.index') }}" class="rounded-lg bg-[#192522] px-3 py-2 text-xs font-bold text-white">Terceros</a>
            </div>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#f3f5f1] px-4 py-6 sm:px-8">
        <div class="mx-auto max-w-7xl">
            <section class="rounded-2xl bg-[#227c70] p-6 text-white shadow-lg shadow-[#227c70]/15 sm:p-8">
                <p class="text-[11px] font-bold uppercase tracking-[0.22em] text-[#b8e3d7]">Centro de gestión laboral</p>
                <h1 class="mt-3 text-3xl font-black tracking-tight">Una nómina, todos sus procesos.</h1>
                <p class="mt-3 max-w-2xl text-sm leading-6 text-[#d8f0e8]">Calcula, revisa y prepara los aportes de tu equipo desde una sola pantalla.</p>
            </section>

            @php
                $payrollModules = [
                    ['label' => 'Liquidación', 'icon' => '◎', 'href' => '#liquidacion', 'active' => true],
                    ['label' => 'Seguridad social', 'icon' => '＋', 'href' => '#seguridad-social', 'active' => false],
                    ['label' => 'Historial', 'icon' => '◷', 'href' => '#historial', 'active' => false],
                ];
                if ($runs->isNotEmpty()) {
                    array_splice($payrollModules, 2, 0, [
                        ['label' => 'Contabilización', 'icon' => '▥', 'href' => '#contabilizacion', 'active' => false],
                        ['label' => 'Desprendibles', 'icon' => '▤', 'href' => '#desprendibles', 'active' => false],
                    ]);
                }
            @endphp
            <nav class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8" aria-label="Submódulos de nómina">
                @foreach ($payrollModules as $module)
                    <a href="{{ $module['href'] }}" class="rounded-xl border {{ $module['active'] ? 'border-[#227c70] bg-[#227c70] text-white' : 'border-[#d7dfd8] bg-white text-[#354d45]' }} p-3 transition hover:-translate-y-0.5 hover:border-[#227c70]">
                        <span class="text-lg">{{ $module['icon'] }}</span>
                        <span class="mt-2 block text-xs font-bold leading-4">{{ $module['label'] }}</span>
                    </a>
                @endforeach
            </nav>

            @if(session('success'))
                <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ $errors->first() }}</div>
            @endif

            @if($selectedRun)
                <div class="mt-5">
                    <x-document-preview
                        title="Nómina"
                        :number="$selectedRun->period"
                        :date="$selectedRun->payment_date?->format('d/m/Y')"
                        :status="ucfirst($selectedRun->status)"
                        :fields="[
                            ['label' => 'Empleados', 'value' => $selectedRun->lines->count()],
                            ['label' => 'Total devengado', 'value' => '$'.number_format((float) $selectedRun->total_gross, 2)],
                            ['label' => 'Deducciones', 'value' => '$'.number_format((float) $selectedRun->total_deductions, 2)],
                        ]"
                        :columns="[
                            ['key' => 'employee.name', 'label' => 'Empleado'],
                            ['key' => 'salary', 'label' => 'Salario'],
                            ['key' => 'net_pay', 'label' => 'Neto a pagar'],
                            ['key' => 'employer_cost', 'label' => 'Costo empresa'],
                        ]"
                        :rows="$selectedRun->lines"
                        :totals="[
                            ['label' => 'Neto a pagar', 'value' => '$'.number_format((float) $selectedRun->total_net, 2)],
                            ['label' => 'Costo empleador', 'value' => '$'.number_format((float) $selectedRun->total_employer_cost, 2)],
                        ]"
                        :accounting-url="$selectedRun->accounting_voucher_id ? route('accounting.vouchers.accounting', $selectedRun->accounting_voucher_id) : null"
                        :accounting-action="$selectedRun->accounting_voucher_id ? null : route('payroll.account', $selectedRun)"
                        :accounting-message="$selectedRun->accounting_voucher_id ? null : 'La nómina aún no tiene contabilización.'"
                        :actions="[['label' => 'Abrir nómina', 'url' => route('payroll.show', $selectedRun)]]"
                    />
                </div>
            @endif

            <div class="mt-5 grid gap-5 lg:grid-cols-[1fr_360px]">
                <section id="liquidacion" class="rounded-2xl border border-[#d7dfd8] bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#d96b4c]">01 / Liquidación</p><h2 class="mt-1 text-xl font-black text-[#192522]">Calcular nómina</h2><p class="mt-1 text-xs text-[#71807a]">Revisa los valores antes de contabilizar o generar seguridad social.</p></div>
                        <span class="rounded-full bg-[#fff8df] px-3 py-1 text-xs font-bold text-[#8b6811]">Borrador de cálculo</span>
                    </div>
                    <form method="POST" action="{{ route('payroll.calculate') }}" class="mt-6" id="payroll-liquidation-form">
                        @csrf
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <label class="text-xs font-bold text-[#52635b]">Periodo<input type="month" name="period" required value="{{ now()->format('Y-m') }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                            <label class="text-xs font-bold text-[#52635b]">Desde<input type="date" name="period_start" value="{{ now()->startOfMonth()->toDateString() }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                            <label class="text-xs font-bold text-[#52635b]">Hasta<input type="date" name="period_end" value="{{ now()->endOfMonth()->toDateString() }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                            <label class="text-xs font-bold text-[#52635b]">Fecha de pago<input type="date" name="payment_date" required value="{{ now()->toDateString() }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                        </div>
                        <div class="mt-6 overflow-x-auto rounded-xl border border-[#d7dfd8]">
                            <table class="w-full min-w-[920px] text-left text-sm">
                                <thead class="bg-[#192522] text-xs uppercase text-white"><tr><th class="p-3">Empleado</th><th class="p-3">Salario mensual</th><th class="p-3">Días</th><th class="p-3">Conceptos devengados y deducciones</th><th class="p-3 text-right">Subtotal</th></tr></thead>
                                <tbody class="divide-y divide-[#e6ede8]">
                                    @forelse($employees as $index => $employee)
                                        <tr class="payroll-employee" data-index="{{ $index }}">
                                            <td class="p-3 align-top font-semibold text-[#192522]">{{ $employee->name }}<input type="hidden" name="employees[{{ $index }}][third_party_id]" value="{{ $employee->id }}"></td>
                                            <td class="p-3 align-top"><input name="employees[{{ $index }}][salary]" type="number" min="0" step="0.01" required value="{{ $employee->contracts->first()?->salary ?: '' }}" class="payroll-salary w-32 rounded-lg border-[#cbd6cf] text-sm"></td>
                                            <td class="p-3 align-top"><input name="employees[{{ $index }}][worked_days]" type="number" min="0" max="31" step="0.5" value="30" class="payroll-days w-20 rounded-lg border-[#cbd6cf] text-sm"></td>
                                            <td class="p-3 align-top">
                                                <div class="concept-list grid gap-2"></div>
                                                <button type="button" class="add-payroll-concept mt-2 rounded-lg border border-[#cbd6cf] px-3 py-2 text-xs font-bold text-[#227c70]">+ Agregar concepto</button>
                                            </td>
                                            <td class="p-3 align-top text-right"><strong class="payroll-subtotal text-lg text-[#192522]">$0.00</strong><p class="mt-1 text-[10px] text-[#71807a]">Neto estimado</p></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="p-4 text-[#71807a]">Registra terceros con perfil Empleado y contrato activo primero.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <button @disabled($employees->isEmpty()) class="mt-5 rounded-lg bg-[#227c70] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#1b655c] disabled:cursor-not-allowed disabled:opacity-50">Calcular automáticamente</button>
                    </form>
                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            const factors = { hed: 1.25, hen: 1.75, hedf: 2.00, henf: 2.50, rn: 1.35, rd: 1.75, rnfd: 2.50 };
                            const concepts = {
                                hed: 'Hora extra diurna', hen: 'Hora extra nocturna', hedf: 'Hora extra dominical/festiva diurna', henf: 'Hora extra dominical/festiva nocturna',
                                rn: 'Recargo nocturno', rd: 'Recargo dominical/festivo diurno', rnfd: 'Recargo nocturno dominical/festivo',
                                service_bonus: 'Prima', vacation_enjoyed: 'Vacaciones disfrutadas', vacation_compensated: 'Vacaciones compensadas',
                                transport: 'Auxilio de transporte', other_earning: 'Otro devengo', other_deduction: 'Otra deducción'
                            };
                            document.querySelectorAll('.payroll-employee').forEach((row) => {
                                row.querySelector('.add-payroll-concept').addEventListener('click', () => addConcept(row));
                                row.addEventListener('input', () => calculateRow(row));
                                row.addEventListener('change', (event) => {
                                    if (event.target.matches('.concept-type')) toggleConceptFields(event.target.closest('.concept-row'));
                                    calculateRow(row);
                                });
                            });
                            function addConcept(row) {
                                const list = row.querySelector('.concept-list');
                                const index = list.children.length;
                                const employeeIndex = row.dataset.index;
                                const conceptRow = document.createElement('div');
                                conceptRow.className = 'concept-row grid gap-2 rounded-lg border border-[#d7dfd8] p-2 sm:grid-cols-[150px_70px_70px_90px_auto]';
                                conceptRow.innerHTML = `<select name="employees[${employeeIndex}][concepts][${index}][type]" class="concept-type rounded border-[#cbd6cf] text-xs" required><option value="">Concepto</option>${Object.entries(concepts).map(([key,label]) => `<option value="${key}">${label}</option>`).join('')}</select><input name="employees[${employeeIndex}][concepts][${index}][hours]" type="number" min="0" step="0.25" placeholder="Horas" class="concept-hours hidden rounded border-[#cbd6cf] text-xs"><input name="employees[${employeeIndex}][concepts][${index}][days]" type="number" min="0" step="0.5" placeholder="Días" class="concept-days hidden rounded border-[#cbd6cf] text-xs"><input name="employees[${employeeIndex}][concepts][${index}][amount]" type="number" step="0.01" placeholder="Valor" class="concept-amount hidden rounded border-[#cbd6cf] text-xs"><button type="button" class="remove-concept text-xs font-bold text-red-600">Quitar</button>`;
                                conceptRow.querySelector('.remove-concept').addEventListener('click', () => { conceptRow.remove(); calculateRow(row); });
                                list.appendChild(conceptRow);
                            }
                            function toggleConceptFields(conceptRow) {
                                const type = conceptRow.querySelector('.concept-type').value;
                                const overtime = ['hed','hen','hedf','henf','rn','rd','rnfd'].includes(type);
                                const days = ['service_bonus','vacation_enjoyed','vacation_compensated'].includes(type);
                                const amount = ['other_earning','other_deduction'].includes(type);
                                conceptRow.querySelector('.concept-hours').classList.toggle('hidden', !overtime);
                                conceptRow.querySelector('.concept-days').classList.toggle('hidden', !days);
                                conceptRow.querySelector('.concept-amount').classList.toggle('hidden', !amount);
                            }
                            function calculateRow(row) {
                                const salary = Number(row.querySelector('.payroll-salary').value || 0);
                                const days = Number(row.querySelector('.payroll-days').value || 0);
                                const base = salary / 30 * days;
                                const hourValue = (salary / 30 * (days / 30)) / 8;
                                let gross = base;
                                let deductions = 0;
                                row.querySelectorAll('.concept-row').forEach((conceptRow) => {
                                    const type = conceptRow.querySelector('.concept-type').value;
                                    if (factors[type]) gross += hourValue * factors[type] * Number(conceptRow.querySelector('.concept-hours').value || 0);
                                    if (type === 'service_bonus') gross += salary * Number(conceptRow.querySelector('.concept-days').value || 0) / 360;
                                    if (['vacation_enjoyed','vacation_compensated'].includes(type)) gross += salary * Number(conceptRow.querySelector('.concept-days').value || 0) / 720;
                                    if (type === 'transport' && salary <= 3501810) gross += 200000;
                                    if (type === 'other_earning') gross += Number(conceptRow.querySelector('.concept-amount').value || 0);
                                    if (type === 'other_deduction') deductions += Number(conceptRow.querySelector('.concept-amount').value || 0);
                                });
                                deductions += gross * 0.08;
                                const net = gross - deductions;
                                row.querySelector('.payroll-subtotal').textContent = '$' + net.toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            }
                        });
                    </script>
                </section>

                <aside id="seguridad-social" class="rounded-2xl bg-[#192522] p-5 text-white sm:p-6">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#f5c96a]">02 / Seguridad social</p>
                    <h2 class="mt-2 text-xl font-black">Preparar la PILA</h2>
                    <p class="mt-3 text-sm leading-6 text-[#b9c9c1]">El archivo de preparación ya incluye EPS, AFP, ARL (por clase de riesgo) y caja de compensación de cada empleado, calculados automáticamente desde su contrato.</p>
                    <div class="mt-6 grid gap-3 text-xs"><div class="flex justify-between border-b border-white/10 pb-3"><span class="text-[#b9c9c1]">Afiliaciones</span><span class="font-bold text-[#86c8bb]">Desde el contrato</span></div><div class="flex justify-between border-b border-white/10 pb-3"><span class="text-[#b9c9c1]">Archivo plano</span><span class="font-bold text-[#f5c96a]">Descarga manual</span></div><div class="flex justify-between"><span class="text-[#b9c9c1]">Validación</span><span class="font-bold text-[#86c8bb]">Preparada</span></div></div>
                    @if($runs->isNotEmpty())
                        <a href="{{ route('payroll.social-security.file', $runs->first()) }}" class="mt-7 block rounded-lg bg-[#f5c96a] px-4 py-2.5 text-center text-sm font-bold text-[#263b36]">Descargar preparación SS</a>
                        <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => 'seguridad_social']) }}" class="mt-3 block rounded-lg border border-white/20 px-4 py-2.5 text-center text-sm font-bold text-white">Registrar pago de seguridad social</a>
                    @else
                        <p class="mt-7 rounded-lg border border-white/20 px-4 py-2.5 text-center text-xs text-[#b9c9c1]">Calcula una nómina para preparar la planilla.</p>
                    @endif
                    @if($socialSecurityOperator?->social_security_operator_url)
                        <a href="{{ $socialSecurityOperator->social_security_operator_url }}" target="_blank" class="mt-3 block rounded-lg border border-white/20 px-4 py-2.5 text-center text-sm font-bold text-white">↗ Ir a {{ $socialSecurityOperator->social_security_operator_name ?? 'Enlace Operativo' }}</a>
                    @else
                        <a href="{{ route('admin.index') }}" class="mt-3 block rounded-lg border border-white/20 px-4 py-2.5 text-center text-xs text-[#b9c9c1]">Configura tu operador de PILA en Administración</a>
                    @endif
                    @if($runs->isNotEmpty())
                        <form method="POST" action="{{ route('payroll.social-security.errors.import', $runs->first()) }}" enctype="multipart/form-data" class="mt-3 grid gap-2">
                            @csrf
                            <input type="file" name="file" accept=".csv,.txt" class="text-xs text-[#b9c9c1]" required>
                            <button class="rounded-lg border border-white/20 px-4 py-2 text-xs font-bold text-white">Importar errores de Enlace</button>
                        </form>
                    @endif
                    @if($socialSecurityErrors->isNotEmpty())
                        <div class="mt-5 max-h-48 overflow-y-auto rounded-lg border border-white/10 text-xs">
                            @foreach($socialSecurityErrors as $error)
                                <div class="border-b border-white/10 p-2 last:border-0">
                                    <p class="font-bold text-[#f5c96a]">{{ $error->employee?->name ?? 'Sin identificar' }}@if($error->line_number) · Línea {{ $error->line_number }}@endif</p>
                                    <p class="mt-0.5 text-[#b9c9c1]">{{ $error->message }}</p>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </aside>
            </div>

            <section id="historial" class="mt-5 rounded-2xl border border-[#d7dfd8] bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#d96b4c]">03 / Historial</p>
                        <h2 class="mt-1 text-xl font-black text-[#192522]">Últimas nóminas</h2>
                    </div>
                    <span class="rounded-full bg-[#edf7f4] px-3 py-1 text-xs font-bold text-[#227c70]">{{ $runs->count() }} periodos</span>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                    @forelse($runs as $run)
                        <article class="rounded-xl border border-[#d7dfd8] bg-[#f8faf8] p-4">
                            @php $isFirstRun = $loop->first; @endphp
                            <div class="flex justify-between gap-3">
                                <span class="font-black text-[#192522]">{{ $run->period }}</span>
                                <span class="text-xs font-bold text-[#227c70]">{{ ucfirst($run->status) }}</span>
                            </div>
                            <p class="mt-2 text-xs text-[#71807a]">Pago: {{ $run->payment_date->format('d/m/Y') }}</p>
                            <p class="mt-3 text-sm font-bold text-[#192522]">Neto: ${{ number_format($run->total_net, 2) }}</p>
                            <div id="{{ $isFirstRun ? 'contabilizacion' : 'contabilizacion-'.$run->id }}" class="mt-2 flex flex-wrap gap-x-3 gap-y-1">
                                <a href="{{ route('payroll.index', ['preview' => $run->id]) }}" class="inline-block text-xs font-bold text-[#227c70]">Vista previa</a>
                                <a href="{{ route('payroll.show', $run) }}" class="inline-block text-xs font-bold text-[#227c70]">Ver nómina</a>
                                <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => 'egreso']) }}" class="inline-block text-xs font-bold text-[#227c70]">Registrar pago de nómina</a>
                                <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => 'seguridad_social']) }}" class="inline-block text-xs font-bold text-[#227c70]">Registrar pago de seguridad social</a>
                            </div>
                            @if($run->accounting_voucher_id)
                                <a href="{{ route('accounting.vouchers.accounting', $run->accounting_voucher_id) }}" target="_blank" class="mt-2 ml-3 inline-block text-xs font-bold text-[#227c70]">Ver contabilización</a>
                            @else
                                <form method="POST" action="{{ route('payroll.account', $run) }}" class="mt-2 ml-3 inline-block" onsubmit="return confirm('¿Contabilizar esta nómina ahora?')">
                                    @csrf
                                    <button type="submit" class="text-xs font-bold text-[#b65338]">Contabilizar ahora</button>
                                </form>
                            @endif
                            <div id="{{ $isFirstRun ? 'desprendibles' : 'desprendibles-'.$run->id }}" class="mt-3 border-t border-[#d7dfd8] pt-2">
                                <h3 class="text-[10px] font-bold uppercase text-[#71807a]">Desprendibles</h3>
                                @foreach($run->lines as $line)
                                    <div class="mt-2 flex items-center justify-between gap-3 text-xs">
                                        <span>{{ $line->employee?->name }}</span>
                                        @if($line->employee?->email)
                                            <form method="POST" action="{{ route('payroll.email', $line) }}">
                                                @csrf
                                                <button class="font-bold text-[#227c70]">Enviar</button>
                                            </form>
                                        @else
                                            <span class="text-red-600">Sin correo</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <p class="text-sm text-[#71807a]">Aún no hay nóminas calculadas.</p>
                    @endforelse
                </div>
            </section>

        </div>
    </div>
    <x-voucher-modal />
</x-app-layout>
