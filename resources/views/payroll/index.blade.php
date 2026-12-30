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
                                        <tr class="payroll-employee" data-index="{{ $index }}" data-third-party-id="{{ $employee->id }}" data-employee-name="{{ $employee->name }}">
                                            <td class="p-3 align-top font-semibold text-[#192522]">{{ $employee->name }}<input type="hidden" name="employees[{{ $index }}][third_party_id]" value="{{ $employee->id }}"></td>
                                            <td class="p-3 align-top"><input name="employees[{{ $index }}][salary]" type="number" min="0" step="0.01" required value="{{ $employee->contracts->first()?->salary ?: '' }}" class="payroll-salary w-32 rounded-lg border-[#cbd6cf] text-sm"></td>
                                            <td class="p-3 align-top"><input name="employees[{{ $index }}][worked_days]" type="number" min="0" max="31" step="0.5" value="30" class="payroll-days w-20 rounded-lg border-[#cbd6cf] text-sm"></td>
                                            <td class="p-3 align-top">
                                                <div class="concept-list hidden"></div>
                                                <p class="concept-summary text-xs text-[#71807a]">Sin conceptos adicionales.</p>
                                                <button type="button" class="open-concept-dialog mt-2 rounded-lg border border-[#cbd6cf] px-3 py-2 text-xs font-bold text-[#227c70]">⚙ Liquidar conceptos</button>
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

                    <dialog id="payroll-concept-dialog" class="w-full max-w-2xl rounded-xl p-0 shadow-xl backdrop:bg-black/50">
                        <div class="max-h-[85vh] overflow-y-auto p-6">
                            <div class="flex items-center justify-between gap-4 border-b border-[#e6ede8] pb-3">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#d96b4c]">Liquidar conceptos</p>
                                    <h3 id="concept-dialog-employee-name" class="mt-0.5 text-lg font-black text-[#192522]"></h3>
                                </div>
                                <button type="button" class="concept-dialog-close rounded-lg border border-[#cbd6cf] px-3 py-1.5 text-xs font-bold text-[#52635b]">Cerrar ✕</button>
                            </div>

                            <div class="mt-4 rounded-lg bg-[#f8faf8] p-3 text-sm">
                                <div class="flex items-center justify-between"><span class="font-bold text-[#192522]">Sueldo básico</span><strong id="concept-dialog-basic">$0.00</strong></div>
                                <label class="mt-2 flex items-center justify-between gap-2 border-t border-[#e6ede8] pt-2 text-xs font-bold text-[#52635b]">
                                    <span class="flex items-center gap-2"><input type="checkbox" id="concept-dialog-transport" class="rounded"> Auxilio de transporte</span>
                                    <strong id="concept-dialog-transport-amount">$0.00</strong>
                                </label>
                            </div>

                            <div class="mt-4">
                                <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#71807a]">Horas extra y recargos nocturnos</h4>
                                <div id="concept-dialog-overtime-list" class="mt-2 grid gap-2"></div>
                                <button type="button" id="concept-dialog-add-overtime" class="mt-2 rounded-lg border border-[#cbd6cf] px-3 py-1.5 text-xs font-bold text-[#227c70]">+ Agregar hora extra / recargo</button>
                            </div>

                            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                <div class="rounded-lg border border-[#d7dfd8] p-3">
                                    <label class="text-xs font-bold text-[#52635b]">Vacaciones
                                        <select id="concept-dialog-vacation-type" class="mt-1 w-full rounded border-[#cbd6cf] text-sm">
                                            <option value="">No aplica</option>
                                            <option value="vacation_enjoyed">Vacaciones disfrutadas</option>
                                            <option value="vacation_compensated">Vacaciones compensadas</option>
                                        </select>
                                    </label>
                                    <label class="mt-2 block text-xs font-bold text-[#52635b]">Días<input id="concept-dialog-vacation-days" type="number" min="0" step="0.5" class="mt-1 w-full rounded border-[#cbd6cf] text-sm"></label>
                                    <p class="mt-1 text-xs text-[#71807a]">Valor: <strong id="concept-dialog-vacation-amount">$0.00</strong></p>
                                </div>
                                <div class="rounded-lg border border-[#d7dfd8] p-3">
                                    <label class="text-xs font-bold text-[#52635b]">Prima de servicios · días<input id="concept-dialog-bonus-days" type="number" min="0" step="0.5" class="mt-1 w-full rounded border-[#cbd6cf] text-sm"></label>
                                    <p class="mt-1 text-xs text-[#71807a]">Valor: <strong id="concept-dialog-bonus-amount">$0.00</strong></p>
                                </div>
                            </div>

                            <div class="mt-4 rounded-lg border border-[#d7dfd8] p-3">
                                <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#71807a]">Otros devengos y deducciones</h4>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <label class="text-xs font-bold text-[#52635b]">Otro devengo<input id="concept-dialog-other-earning" type="number" min="0" step="0.01" class="mt-1 w-full rounded border-[#cbd6cf] text-sm" placeholder="$0.00"></label>
                                    <label class="text-xs font-bold text-[#52635b]">Otra deducción<input id="concept-dialog-other-deduction" type="number" min="0" step="0.01" class="mt-1 w-full rounded border-[#cbd6cf] text-sm" placeholder="$0.00"></label>
                                </div>
                            </div>

                            <div class="mt-4 rounded-lg border border-[#d7dfd8] p-3">
                                <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#71807a]">Deducciones de ley (automáticas)</h4>
                                <div class="mt-2 grid gap-1 text-xs text-[#52635b]">
                                    <div class="flex justify-between"><span>Salud empleado (4%)</span><strong id="concept-dialog-health">$0.00</strong></div>
                                    <div class="flex justify-between"><span>Pensión empleado (4%)</span><strong id="concept-dialog-pension">$0.00</strong></div>
                                </div>
                            </div>

                            <div class="mt-4 rounded-lg border border-[#d7dfd8] p-3">
                                <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#71807a]">Préstamo a empleado</h4>
                                <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_160px]">
                                    <select id="concept-dialog-loan-select" class="rounded border-[#cbd6cf] text-sm"><option value="">Sin préstamo pendiente</option></select>
                                    <input id="concept-dialog-loan-amount" type="number" min="0" step="0.01" placeholder="Monto a descontar" class="rounded border-[#cbd6cf] text-sm">
                                </div>
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-xs font-bold text-[#227c70]">+ Registrar nuevo préstamo</summary>
                                    <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                        <input id="concept-dialog-new-loan-amount" type="number" min="1" step="0.01" placeholder="Monto prestado" class="rounded border-[#cbd6cf] text-sm">
                                        <input id="concept-dialog-new-loan-description" type="text" maxlength="255" placeholder="Descripción (opcional)" class="rounded border-[#cbd6cf] text-sm">
                                        <button type="button" id="concept-dialog-new-loan-save" class="rounded bg-[#192522] px-3 py-1.5 text-xs font-bold text-white">Guardar préstamo</button>
                                    </div>
                                </details>
                            </div>

                            <div class="mt-5 flex items-center justify-between gap-3 border-t border-[#e6ede8] pt-4">
                                <p class="text-sm">Neto estimado: <strong id="concept-dialog-net" class="text-lg text-[#227c70]">$0.00</strong></p>
                                <button type="button" id="concept-dialog-save" class="rounded-lg bg-[#227c70] px-5 py-2.5 text-sm font-bold text-white">Guardar conceptos</button>
                            </div>
                        </div>
                    </dialog>

                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            const overtimeFactors = { hed: 1.25, hen: 1.75, hedf: 2.00, henf: 2.50, rn: 1.35, rd: 1.75, rnfd: 2.50 };
                            const overtimeLabels = {
                                hed: 'Hora extra diurna (125%)', hen: 'Hora extra nocturna (175%)',
                                hedf: 'Hora extra dominical/festiva diurna (200%)', henf: 'Hora extra dominical/festiva nocturna (250%)',
                                rn: 'Recargo nocturno (135%)', rd: 'Recargo dominical/festivo diurno (175%)', rnfd: 'Recargo nocturno dominical/festivo (250%)',
                            };
                            const minimumWage = {{ (float) $minimumWage }};
                            const transportAllowanceValue = {{ (float) $transportAllowance }};
                            const loansIndexUrl = @json(route('payroll.loans.index'));
                            const loansStoreUrl = @json(route('payroll.loans.store'));
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

                            const dialog = document.getElementById('payroll-concept-dialog');
                            const overtimeList = document.getElementById('concept-dialog-overtime-list');
                            let currentRow = null;
                            let overtimeEntries = [];

                            document.querySelectorAll('.open-concept-dialog').forEach((button) => {
                                button.addEventListener('click', () => openDialogForRow(button.closest('.payroll-employee')));
                            });
                            document.querySelectorAll('.concept-dialog-close').forEach((button) => {
                                button.addEventListener('click', () => dialog.close());
                            });
                            document.getElementById('concept-dialog-add-overtime').addEventListener('click', () => {
                                overtimeEntries.push({ type: '', hours: 0 });
                                renderOvertimeEntries();
                            });
                            ['concept-dialog-transport', 'concept-dialog-vacation-type', 'concept-dialog-vacation-days', 'concept-dialog-bonus-days', 'concept-dialog-other-earning', 'concept-dialog-other-deduction', 'concept-dialog-loan-amount'].forEach((id) => {
                                document.getElementById(id).addEventListener('input', recalculateDialog);
                                document.getElementById(id).addEventListener('change', recalculateDialog);
                            });
                            document.getElementById('concept-dialog-save').addEventListener('click', saveDialogToRow);
                            document.getElementById('concept-dialog-new-loan-save').addEventListener('click', saveNewLoan);

                            function openDialogForRow(row) {
                                currentRow = row;
                                document.getElementById('concept-dialog-employee-name').textContent = row.dataset.employeeName;
                                overtimeEntries = JSON.parse(row.dataset.overtimeEntries || '[]');
                                document.getElementById('concept-dialog-transport').checked = row.dataset.transport === '1' || (row.dataset.transport === undefined && isTransportEligible());
                                document.getElementById('concept-dialog-vacation-type').value = row.dataset.vacationType || '';
                                document.getElementById('concept-dialog-vacation-days').value = row.dataset.vacationDays || '';
                                document.getElementById('concept-dialog-bonus-days').value = row.dataset.bonusDays || '';
                                document.getElementById('concept-dialog-other-earning').value = row.dataset.otherEarning || '';
                                document.getElementById('concept-dialog-other-deduction').value = row.dataset.otherDeduction || '';
                                document.getElementById('concept-dialog-loan-amount').value = row.dataset.loanAmount || '';
                                renderOvertimeEntries();
                                loadLoans(row.dataset.thirdPartyId, row.dataset.loanId || '');
                                recalculateDialog();
                                dialog.showModal();
                            }

                            function isTransportEligible() {
                                const salary = Number(currentRow?.querySelector('.payroll-salary')?.value || 0);
                                return salary > 0 && salary <= 2 * minimumWage;
                            }

                            function renderOvertimeEntries() {
                                overtimeList.innerHTML = '';
                                overtimeEntries.forEach((entry, index) => {
                                    const entryRow = document.createElement('div');
                                    entryRow.className = 'grid gap-2 rounded-lg border border-[#d7dfd8] p-2 sm:grid-cols-[1fr_90px_auto]';
                                    entryRow.innerHTML = `<select class="overtime-type rounded border-[#cbd6cf] text-xs"><option value="">Tipo</option>${Object.entries(overtimeLabels).map(([key, label]) => `<option value="${key}" ${entry.type === key ? 'selected' : ''}>${label}</option>`).join('')}</select><input type="number" min="0" step="0.25" placeholder="Horas" class="overtime-hours rounded border-[#cbd6cf] text-xs" value="${entry.hours || ''}"><button type="button" class="remove-overtime text-xs font-bold text-red-600">Quitar</button>`;
                                    entryRow.querySelector('.overtime-type').addEventListener('change', (event) => { overtimeEntries[index].type = event.target.value; recalculateDialog(); });
                                    entryRow.querySelector('.overtime-hours').addEventListener('input', (event) => { overtimeEntries[index].hours = Number(event.target.value || 0); recalculateDialog(); });
                                    entryRow.querySelector('.remove-overtime').addEventListener('click', () => { overtimeEntries.splice(index, 1); renderOvertimeEntries(); recalculateDialog(); });
                                    overtimeList.appendChild(entryRow);
                                });
                            }

                            function loadLoans(thirdPartyId, selectedLoanId) {
                                const select = document.getElementById('concept-dialog-loan-select');
                                select.innerHTML = '<option value="">Sin préstamo pendiente</option>';
                                if (!thirdPartyId) return;
                                fetch(`${loansIndexUrl}?third_party_id=${thirdPartyId}`, { headers: { 'Accept': 'application/json' } })
                                    .then((response) => response.json())
                                    .then((data) => {
                                        (data.loans || []).forEach((loan) => {
                                            const option = document.createElement('option');
                                            option.value = loan.id;
                                            option.textContent = `Saldo $${Number(loan.balance).toLocaleString('es-CO', { minimumFractionDigits: 2 })}${loan.description ? ' · ' + loan.description : ''}`;
                                            option.dataset.balance = loan.balance;
                                            if (String(loan.id) === String(selectedLoanId)) option.selected = true;
                                            select.appendChild(option);
                                        });
                                    });
                            }

                            function saveNewLoan() {
                                const amount = Number(document.getElementById('concept-dialog-new-loan-amount').value || 0);
                                const description = document.getElementById('concept-dialog-new-loan-description').value;
                                if (!currentRow || amount <= 0) return;
                                fetch(loansStoreUrl, {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                                    body: JSON.stringify({ third_party_id: currentRow.dataset.thirdPartyId, amount, description }),
                                })
                                    .then((response) => response.json())
                                    .then((data) => {
                                        document.getElementById('concept-dialog-new-loan-amount').value = '';
                                        document.getElementById('concept-dialog-new-loan-description').value = '';
                                        loadLoans(currentRow.dataset.thirdPartyId, data.loan?.id);
                                    });
                            }

                            function recalculateDialog() {
                                if (!currentRow) return;
                                const salary = Number(currentRow.querySelector('.payroll-salary').value || 0);
                                const days = Number(currentRow.querySelector('.payroll-days').value || 30);
                                const hourValue = (salary / 30 * (days / 30)) / 8;

                                const vacationType = document.getElementById('concept-dialog-vacation-type').value;
                                const vacationDays = Number(document.getElementById('concept-dialog-vacation-days').value || 0);
                                const vacationAmount = vacationType && vacationDays > 0 ? vacationValueFor(vacationType, salary, vacationDays) : 0;
                                document.getElementById('concept-dialog-vacation-amount').textContent = formatMoney(vacationAmount);

                                // Días de vacaciones disfrutadas se restan de los días ordinarios para no duplicar el pago.
                                const ordinaryDays = vacationType === 'vacation_enjoyed' ? Math.max(days - vacationDays, 0) : days;
                                const basic = salary / 30 * ordinaryDays;
                                document.getElementById('concept-dialog-basic').textContent = formatMoney(basic);

                                const transportChecked = document.getElementById('concept-dialog-transport').checked;
                                // Auxilio de transporte se prorratea por días ordinarios (no se paga en vacaciones) y no hace parte del IBC.
                                const transportAmount = transportChecked && isTransportEligible() ? round2(transportAllowanceValue / 30 * ordinaryDays) : 0;
                                document.getElementById('concept-dialog-transport-amount').textContent = formatMoney(transportAmount);

                                let overtimeTotal = 0;
                                overtimeEntries.forEach((entry) => {
                                    if (overtimeFactors[entry.type]) overtimeTotal += hourValue * overtimeFactors[entry.type] * (entry.hours || 0);
                                });

                                const bonusDays = Number(document.getElementById('concept-dialog-bonus-days').value || 0);
                                const bonusAmount = bonusDays > 0 ? salary * bonusDays / 360 : 0;
                                document.getElementById('concept-dialog-bonus-amount').textContent = formatMoney(bonusAmount);

                                const otherEarning = Number(document.getElementById('concept-dialog-other-earning').value || 0);
                                const otherDeduction = Number(document.getElementById('concept-dialog-other-deduction').value || 0);
                                const loanSelect = document.getElementById('concept-dialog-loan-select');
                                const loanBalance = Number(loanSelect.options[loanSelect.selectedIndex]?.dataset.balance || 0);
                                const loanAmountInput = document.getElementById('concept-dialog-loan-amount');
                                if (loanBalance && Number(loanAmountInput.value || 0) > loanBalance) loanAmountInput.value = loanBalance;
                                const loanAmount = loanSelect.value ? Number(loanAmountInput.value || 0) : 0;

                                const contributionBase = basic + overtimeTotal + vacationAmount + bonusAmount + otherEarning;
                                const gross = contributionBase + transportAmount;
                                const healthEmployee = contributionBase * 0.04;
                                const pensionEmployee = contributionBase * 0.04;
                                document.getElementById('concept-dialog-health').textContent = formatMoney(healthEmployee);
                                document.getElementById('concept-dialog-pension').textContent = formatMoney(pensionEmployee);

                                const net = gross - healthEmployee - pensionEmployee - otherDeduction - loanAmount;
                                document.getElementById('concept-dialog-net').textContent = formatMoney(net);
                            }

                            function formatMoney(value) {
                                return '$' + Number(value || 0).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            }

                            function round2(value) {
                                return Math.round((value + Number.EPSILON) * 100) / 100;
                            }

                            // Disfrutadas: salario diario ordinario (Art. 192 CST). Compensadas en dinero: divisor 720.
                            function vacationValueFor(type, salary, days) {
                                return type === 'vacation_enjoyed' ? (salary / 30 * days) : (salary * days / 720);
                            }

                            function saveDialogToRow() {
                                if (!currentRow) return;
                                const employeeIndex = currentRow.dataset.index;
                                const list = currentRow.querySelector('.concept-list');
                                list.innerHTML = '';
                                let conceptIndex = 0;
                                const summaryParts = [];

                                function addConcept(type, fields) {
                                    list.insertAdjacentHTML('beforeend', `<input type="hidden" name="employees[${employeeIndex}][concepts][${conceptIndex}][type]" value="${type}">`);
                                    Object.entries(fields || {}).forEach(([field, value]) => {
                                        list.insertAdjacentHTML('beforeend', `<input type="hidden" name="employees[${employeeIndex}][concepts][${conceptIndex}][${field}]" value="${value}">`);
                                    });
                                    conceptIndex++;
                                }

                                const transportChecked = document.getElementById('concept-dialog-transport').checked;
                                currentRow.dataset.transport = transportChecked ? '1' : '0';
                                if (transportChecked && isTransportEligible()) {
                                    addConcept('transport', {});
                                    summaryParts.push('Auxilio de transporte');
                                }

                                overtimeEntries = overtimeEntries.filter((entry) => entry.type && entry.hours > 0);
                                currentRow.dataset.overtimeEntries = JSON.stringify(overtimeEntries);
                                overtimeEntries.forEach((entry) => {
                                    addConcept(entry.type, { hours: entry.hours });
                                });
                                if (overtimeEntries.length) summaryParts.push(overtimeEntries.length + ' hora(s) extra/recargo');

                                const vacationType = document.getElementById('concept-dialog-vacation-type').value;
                                const vacationDays = Number(document.getElementById('concept-dialog-vacation-days').value || 0);
                                currentRow.dataset.vacationType = vacationType;
                                currentRow.dataset.vacationDays = vacationDays || '';
                                if (vacationType && vacationDays > 0) {
                                    addConcept(vacationType, { days: vacationDays });
                                    summaryParts.push('Vacaciones');
                                }

                                const bonusDays = Number(document.getElementById('concept-dialog-bonus-days').value || 0);
                                currentRow.dataset.bonusDays = bonusDays || '';
                                if (bonusDays > 0) {
                                    addConcept('service_bonus', { days: bonusDays });
                                    summaryParts.push('Prima');
                                }

                                const otherEarning = Number(document.getElementById('concept-dialog-other-earning').value || 0);
                                currentRow.dataset.otherEarning = otherEarning || '';
                                if (otherEarning > 0) {
                                    addConcept('other_earning', { amount: otherEarning });
                                    summaryParts.push('Otro devengo');
                                }

                                const otherDeduction = Number(document.getElementById('concept-dialog-other-deduction').value || 0);
                                currentRow.dataset.otherDeduction = otherDeduction || '';
                                if (otherDeduction > 0) {
                                    addConcept('other_deduction', { amount: otherDeduction });
                                    summaryParts.push('Otra deducción');
                                }

                                const loanSelect = document.getElementById('concept-dialog-loan-select');
                                const loanAmount = Number(document.getElementById('concept-dialog-loan-amount').value || 0);
                                currentRow.dataset.loanId = loanSelect.value || '';
                                currentRow.dataset.loanAmount = loanAmount || '';
                                if (loanSelect.value && loanAmount > 0) {
                                    addConcept('loan_deduction', { amount: loanAmount, loan_id: loanSelect.value });
                                    summaryParts.push('Abono a préstamo');
                                }

                                currentRow.querySelector('.concept-summary').textContent = summaryParts.length ? summaryParts.join(' · ') : 'Sin conceptos adicionales.';
                                updateRowSubtotal(currentRow);
                                dialog.close();
                            }

                            function updateRowSubtotal(row) {
                                const salary = Number(row.querySelector('.payroll-salary').value || 0);
                                const days = Number(row.querySelector('.payroll-days').value || 30);
                                const hourValue = (salary / 30 * (days / 30)) / 8;
                                const vacationDays = Number(row.dataset.vacationDays || 0);
                                const ordinaryDays = row.dataset.vacationType === 'vacation_enjoyed' ? Math.max(days - vacationDays, 0) : days;
                                const basic = salary / 30 * ordinaryDays;
                                const transportAmount = row.dataset.transport === '1' && salary > 0 && salary <= 2 * minimumWage ? round2(transportAllowanceValue / 30 * ordinaryDays) : 0;
                                let overtimeTotal = 0;
                                (JSON.parse(row.dataset.overtimeEntries || '[]')).forEach((entry) => {
                                    if (overtimeFactors[entry.type]) overtimeTotal += hourValue * overtimeFactors[entry.type] * (entry.hours || 0);
                                });
                                const vacationAmount = row.dataset.vacationType && vacationDays > 0 ? vacationValueFor(row.dataset.vacationType, salary, vacationDays) : 0;
                                const bonusAmount = Number(row.dataset.bonusDays || 0) > 0 ? salary * Number(row.dataset.bonusDays) / 360 : 0;
                                const otherEarning = Number(row.dataset.otherEarning || 0);
                                const otherDeduction = Number(row.dataset.otherDeduction || 0);
                                const loanAmount = Number(row.dataset.loanAmount || 0);

                                const contributionBase = basic + overtimeTotal + vacationAmount + bonusAmount + otherEarning;
                                const gross = contributionBase + transportAmount;
                                const net = gross - contributionBase * 0.08 - otherDeduction - loanAmount;
                                row.querySelector('.payroll-subtotal').textContent = formatMoney(net);
                            }

                            document.querySelectorAll('.payroll-employee').forEach((row) => {
                                row.querySelectorAll('.payroll-salary, .payroll-days').forEach((input) => {
                                    input.addEventListener('input', () => updateRowSubtotal(row));
                                });
                                updateRowSubtotal(row);
                            });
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
                    <div class="flex items-center gap-3">
                        <div class="flex gap-1 rounded-lg border border-[#d7dfd8] bg-[#f8faf8] p-1 text-xs font-bold">
                            <a href="{{ route('payroll.index') }}#historial" class="rounded px-3 py-1.5 {{ $showArchived ?? false ? 'text-[#52635b]' : 'bg-[#227c70] text-white' }}">Activas</a>
                            <a href="{{ route('payroll.index', ['archived' => 1]) }}#historial" class="rounded px-3 py-1.5 {{ $showArchived ?? false ? 'bg-[#227c70] text-white' : 'text-[#52635b]' }}">Archivadas</a>
                        </div>
                        <span class="rounded-full bg-[#edf7f4] px-3 py-1 text-xs font-bold text-[#227c70]">{{ $runs->count() }} periodos</span>
                    </div>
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
                            <div class="mt-2 ml-3 inline-flex flex-wrap gap-x-3 gap-y-1">
                                @if($run->archived_at)
                                    <form method="POST" action="{{ route('payroll.unarchive', $run) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button class="text-xs font-bold text-[#52635b]">Restaurar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('payroll.archive', $run) }}" class="inline" onsubmit="return confirm('¿Archivar esta nómina?')">
                                        @csrf
                                        @method('PATCH')
                                        <button class="text-xs font-bold text-[#52635b]">Archivar</button>
                                    </form>
                                @endif
                            </div>
                            <div id="{{ $isFirstRun ? 'desprendibles' : 'desprendibles-'.$run->id }}" class="mt-3 border-t border-[#d7dfd8] pt-2">
                                <h3 class="text-[10px] font-bold uppercase text-[#71807a]">Desprendibles</h3>
                                @foreach($run->lines as $line)
                                    @php $lineConcepts = $line->liquidation_concepts ?? []; @endphp
                                    <div class="mt-2 border-b border-[#edf1ee] pb-2 last:border-0">
                                        <div class="flex items-center justify-between gap-3 text-xs">
                                            <span>{{ $line->employee?->name }}</span>
                                            <div class="flex items-center gap-2">
                                                <a href="{{ route('payroll.lines.edit', $line) }}" class="font-bold text-blue-600">Editar</a>
                                                <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => 'ajuste_contable', 'third_party_id' => $line->third_party_id, 'subject' => $line->employee?->name.' - '.$run->period]) }}" class="font-bold text-amber-700">Nota de ajuste</a>
                                                @if($line->employee?->email)
                                                    <form method="POST" action="{{ route('payroll.email', $line) }}">
                                                        @csrf
                                                        <button class="font-bold text-[#227c70]">Enviar</button>
                                                    </form>
                                                @else
                                                    <span class="text-red-600">Sin correo</span>
                                                @endif
                                            </div>
                                        </div>
                                        @if(!empty($lineConcepts['earnings']))
                                            <details class="mt-1">
                                                <summary class="cursor-pointer text-[10px] font-bold text-[#227c70]">Ver detalle de devengados</summary>
                                                <ul class="mt-1 space-y-0.5 text-[11px] text-[#71807a]">
                                                    @foreach($lineConcepts['earnings'] as $item)
                                                        <li class="flex justify-between gap-2"><span>{{ $item['concept'] }}</span><span class="font-semibold">${{ number_format($item['amount'], 2) }}</span></li>
                                                    @endforeach
                                                </ul>
                                            </details>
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
