<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.25em] text-[#d96b4c]">SU+ GESTION EMPRESARIAL / Nómina</p>
                <h2 class="mt-1 text-2xl font-black tracking-tight text-[#192522]">Editar línea de nómina</h2>
            </div>
            <a href="{{ route('payroll.show', $line->payrollRun) }}" class="rounded-lg border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70]">← Volver a la nómina</a>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#f3f5f1] px-4 py-6 sm:px-8">
        <div class="mx-auto max-w-5xl">
            @if($errors->any())
                <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-2xl border border-[#d7dfd8] bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#71807a]">{{ $line->payrollRun->period }}</p>
                <h3 class="mt-1 text-xl font-black text-[#192522]">{{ $line->employee?->name }}</h3>
                @if($line->payrollRun->accounting_voucher_id)
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700">Esta nómina ya está contabilizada. Si editas esta línea, revisa y ajusta el comprobante contable correspondiente.</p>
                @endif

                <form method="POST" action="{{ route('payroll.lines.update', $line) }}" class="mt-6" id="payroll-line-form">
                    @csrf
                    @method('PUT')

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs font-bold text-[#52635b]">Salario mensual
                            <input type="number" name="salary" min="0" step="0.01" required value="{{ old('salary', $input['salary'] ?? $line->salary) }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                        </label>
                        <label class="text-xs font-bold text-[#52635b]">Días trabajados
                            <input type="number" name="worked_days" min="0" max="31" step="0.5" value="{{ old('worked_days', $input['worked_days'] ?? $line->worked_days) }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                        </label>
                    </div>

                    <div class="mt-6">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-black text-[#192522]">Conceptos (horas extra, vacaciones, prima, otros devengos/deducciones, préstamos)</h4>
                            <button type="button" id="add-concept-row" class="rounded-lg border border-[#cbd6cf] px-3 py-1.5 text-xs font-bold text-[#227c70]">+ Agregar concepto</button>
                        </div>
                        <div id="concept-rows" class="mt-3 grid gap-2"></div>
                        <p class="mt-2 text-xs text-[#71807a]">Las deducciones legales (salud, pensión, fondo de solidaridad, aportes del empleador y provisiones) se recalculan automáticamente al guardar.</p>
                    </div>

                    <button class="mt-6 rounded-lg bg-[#227c70] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#1b655c]">Guardar cambios</button>
                </form>
            </section>
        </div>
    </div>

    <template id="concept-row-template">
        <div class="concept-row grid gap-2 rounded-lg border border-[#d7dfd8] p-3 sm:grid-cols-[1fr_1fr_auto]">
            <select class="concept-type rounded border-[#cbd6cf] text-sm">
                <option value="hed">Hora extra diurna (125%)</option>
                <option value="hen">Hora extra nocturna (175%)</option>
                <option value="hedf">Hora extra dominical/festiva diurna (200%)</option>
                <option value="henf">Hora extra dominical/festiva nocturna (250%)</option>
                <option value="rn">Recargo nocturno (35%)</option>
                <option value="rd">Recargo dominical/festivo diurno (75%)</option>
                <option value="rnfd">Recargo nocturno dominical/festivo (150%)</option>
                <option value="service_bonus">Prima de servicios</option>
                <option value="vacation_enjoyed">Vacaciones disfrutadas</option>
                <option value="vacation_compensated">Vacaciones compensadas</option>
                <option value="transport">Auxilio de transporte</option>
                <option value="other_earning">Otro devengo</option>
                <option value="other_deduction">Otra deducción</option>
                <option value="loan_deduction">Abono a préstamo</option>
            </select>
            <div class="concept-value-wrapper flex items-center gap-2">
                <input type="number" min="0" step="0.01" placeholder="Valor" class="concept-value w-full rounded border-[#cbd6cf] text-sm">
                <select class="concept-loan hidden w-full rounded border-[#cbd6cf] text-sm">
                    <option value="">Selecciona préstamo</option>
                    @foreach($loans as $loan)
                        <option value="{{ $loan->id }}">{{ $loan->description ?: 'Préstamo' }} · saldo ${{ number_format($loan->balance, 2) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="remove-concept-row rounded-lg border border-red-200 px-3 py-1.5 text-xs font-bold text-red-600">Eliminar</button>
        </div>
    </template>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const container = document.getElementById('concept-rows');
            const template = document.getElementById('concept-row-template');
            const form = document.getElementById('payroll-line-form');
            const hoursTypes = ['hed', 'hen', 'hedf', 'henf', 'rn', 'rd', 'rnfd'];
            const daysTypes = ['service_bonus', 'vacation_enjoyed', 'vacation_compensated'];
            const amountTypes = ['other_earning', 'other_deduction', 'loan_deduction'];

            function updateValuePlaceholder(row) {
                const type = row.querySelector('.concept-type').value;
                const valueInput = row.querySelector('.concept-value');
                const loanSelect = row.querySelector('.concept-loan');
                loanSelect.classList.toggle('hidden', type !== 'loan_deduction');
                valueInput.classList.toggle('hidden', type === 'transport');
                if (hoursTypes.includes(type)) {
                    valueInput.placeholder = 'Horas';
                } else if (daysTypes.includes(type)) {
                    valueInput.placeholder = 'Días';
                } else if (amountTypes.includes(type)) {
                    valueInput.placeholder = 'Monto';
                } else {
                    valueInput.placeholder = 'Valor';
                }
            }

            function addRow(data = {}) {
                const fragment = template.content.cloneNode(true);
                const row = fragment.querySelector('.concept-row');
                const typeSelect = row.querySelector('.concept-type');
                const valueInput = row.querySelector('.concept-value');
                const loanSelect = row.querySelector('.concept-loan');

                if (data.type) {
                    typeSelect.value = data.type;
                }
                if (hoursTypes.includes(typeSelect.value)) {
                    valueInput.value = data.hours ?? '';
                } else if (daysTypes.includes(typeSelect.value)) {
                    valueInput.value = data.days ?? '';
                } else {
                    valueInput.value = data.amount ?? '';
                }
                if (data.loan_id) {
                    loanSelect.value = data.loan_id;
                }

                typeSelect.addEventListener('change', () => updateValuePlaceholder(row));
                row.querySelector('.remove-concept-row').addEventListener('click', () => row.remove());
                updateValuePlaceholder(row);
                container.appendChild(row);
            }

            document.getElementById('add-concept-row').addEventListener('click', () => addRow());

            const existingConcepts = @json($input['concepts'] ?? []);
            existingConcepts.forEach((concept) => addRow(concept));

            form.addEventListener('submit', () => {
                document.querySelectorAll('.concept-row').forEach((row, index) => {
                    const type = row.querySelector('.concept-type').value;
                    const value = row.querySelector('.concept-value').value;
                    const loanId = row.querySelector('.concept-loan').value;

                    const hidden = (name, val) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `concepts[${index}][${name}]`;
                        input.value = val;
                        form.appendChild(input);
                    };

                    hidden('type', type);
                    if (hoursTypes.includes(type)) {
                        hidden('hours', value || 0);
                    } else if (daysTypes.includes(type)) {
                        hidden('days', value || 0);
                    } else if (type !== 'transport') {
                        hidden('amount', value || 0);
                    }
                    if (type === 'loan_deduction') {
                        hidden('loan_id', loanId);
                    }
                });
            });
        });
    </script>
</x-app-layout>
