import { CurrencyPipe, KeyValuePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormArray, FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { BonusCondition, BonusRule, BonusTier, Employee } from '../../models';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService } from '../../services/empleado.service';
import { BonusRuleCatalog, NominaService } from '../../services/nomina.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

const OPERATOR_LABELS: Record<string, string> = {
  '<': 'menor que',
  '<=': 'como máximo',
  '=': 'igual a',
  '>=': 'al menos',
  '>': 'mayor que',
};

/** Cuántas veces cabe cada periodo en un mes, para el aviso de tope de vales. */
const PER_MONTH: Record<string, number> = { weekly: 4.33, biweekly: 2, monthly: 1 };

type Kind = 'bonus' | 'benefit';

/** Plantillas rápidas: llenan el formulario con un caso típico. */
interface Template {
  label: string;
  icon: string;
  kind: Kind;
  values: Partial<Omit<BonusRule, 'amount'>> & { amount?: number };
}

const TEMPLATES: Template[] = [
  {
    label: 'Puntualidad',
    icon: 'alarm',
    kind: 'bonus',
    values: {
      name: 'Bono de puntualidad',
      period: 'monthly',
      tier_metric: 'unjustified_lates',
      tiers: [
        { max: 0, amount: 1000 },
        { max: 2, amount: 400 },
      ],
      conditions: [],
    },
  },
  {
    label: 'Asistencia',
    icon: 'calendar-check',
    kind: 'bonus',
    values: {
      name: 'Bono de asistencia',
      period: 'monthly',
      amount: 500,
      conditions: [{ metric: 'unjustified_absences', operator: '=', value: 0 }],
    },
  },
  {
    label: 'Vales de despensa',
    icon: 'basket',
    kind: 'benefit',
    values: { name: 'Vales de despensa', benefit_type: 'food_vouchers', period: 'monthly', amount: 1000, conditions: [] },
  },
];

/**
 * Bonos y prestaciones. Las dos pestañas usan las mismas reglas (kind):
 * - Bonos: se ganan con la asistencia (puntualidad, asistencia...). Pueden
 *   tener escalones (0 retardos $1000, 1-2 $400) y depender de otro bono.
 * - Prestaciones: vales de despensa, fondo de ahorro, transporte. Se pagan
 *   a todos (o a algunos) y pueden tener condiciones.
 * Cada regla se revisa por su periodo de calendario y se paga en la
 * pre-nómina donde termina ese periodo.
 */
import { SearchOption, SearchSelectComponent } from '../shippets/search-select/search-select.component';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
@Component({
  selector: 'app-bonos',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    NgClass,
    CurrencyPipe,
    KeyValuePipe,
    ReactiveFormsModule,
    ModalComponent,
    PageHeaderComponent,
    SkeletonComponent,
    SearchSelectComponent,
    HelpTipComponent,
  ],
  templateUrl: './bonos.component.html',
  styleUrl: './bonos.component.css',
})
export class BonosComponent implements OnInit {
  loading = true;
  tab: Kind = 'bonus';
  rules: BonusRule[] = [];
  catalog: BonusRuleCatalog | null = null;
  metrics: Record<string, string> = {};
  metricOptions: { key: string; label: string }[] = [];
  operators: string[] = [];
  operatorLabels = OPERATOR_LABELS;
  employees: Employee[] = [];

  /** Opciones del select con búsqueda (nombre + código). */
  get employeeOptions(): SearchOption[] {
    return this.employees.map((e) => ({ value: e.id, label: `${e.first_name} ${e.last_name}`, hint: e.employee_code }));
  }
  templates = TEMPLATES;

  isRuleModalOpen = false;
  editingId: number | null = null;
  ruleForm: FormGroup;

  periods: Record<string, string> = {
    weekly: 'por semana',
    biweekly: 'por quincena',
    monthly: 'por mes',
  };

  /** Explicación de cuándo se revisa y se paga cada periodo. */
  periodHelp: Record<string, string> = {
    weekly: 'Se revisa de lunes a domingo y se paga en la pre-nómina donde termina la semana.',
    biweekly: 'Se revisa del 1 al 15 y del 16 al fin de mes, y se paga en la pre-nómina donde termina cada quincena.',
    monthly: 'Se revisa el mes completo y se paga en la pre-nómina donde termina el mes (la 2.ª quincena).',
  };

  constructor(
    private fb: FormBuilder,
    private nominaService: NominaService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.ruleForm = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      kind: ['bonus' as Kind],
      benefit_type: [null as string | null],
      period: ['monthly', Validators.required],
      amount_type: ['fixed', Validators.required],
      // single = un solo monto · tiers = escalones según una métrica
      mode: ['single'],
      amount: [500, [Validators.min(0)]],
      tier_metric: ['unjustified_lates'],
      tiers: this.fb.array([]),
      conditions: this.fb.array([]),
      requires_rule_ids: [[] as number[]],
      scope: ['all'],
      employee_ids: [[] as number[]],
      visible_to_employees: [true],
      is_active: [true],
      partial_period: ['prorate'],
    });
  }

  ngOnInit(): void {
    this.loadRules();
    this.empleadoService.active().subscribe({
      next: (employees) => (this.employees = employees),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  get conditions(): FormArray {
    return this.ruleForm.get('conditions') as FormArray;
  }

  get tiers(): FormArray {
    return this.ruleForm.get('tiers') as FormArray;
  }

  /** Reglas de la pestaña actual. */
  get visibleRules(): BonusRule[] {
    return this.rules.filter((rule) => (rule.kind ?? 'bonus') === this.tab);
  }

  /** Bonos que esta regla puede exigir (no ella misma). */
  get requirableRules(): BonusRule[] {
    return this.rules.filter((rule) => rule.kind === 'bonus' && rule.id !== this.editingId);
  }

  /**
   * Aviso de vales de despensa: si el monto al mes pasa el 40 % de la UMA,
   * el excedente integra al salario del IMSS (LSS art. 27 fr. VI). No bloquea.
   */
  get foodVouchersOverCap(): boolean {
    const form = this.ruleForm.value;
    if (form.kind !== 'benefit' || form.benefit_type !== 'food_vouchers' || form.amount_type !== 'fixed' || !this.catalog) {
      return false;
    }
    return Number(form.amount) * (PER_MONTH[form.period] ?? 1) > this.catalog.food_vouchers_monthly_cap;
  }

  loadRules(): void {
    this.nominaService.bonusRules().subscribe({
      next: (data) => {
        this.catalog = data;
        this.rules = data.rules;
        this.metrics = data.metrics;
        this.metricOptions = Object.entries(data.metrics).map(([key, label]) => ({ key, label }));
        this.operators = data.operators;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  describe(condition: BonusCondition): string {
    const metric = (this.metrics[condition.metric] ?? condition.metric).toLowerCase();
    return `${metric} ${OPERATOR_LABELS[condition.operator]} ${condition.value}`;
  }

  /** "0 retardos sin justificar", "hasta 2 ...", o "1 a 2 ..." según el escalón anterior. */
  describeTier(rule: BonusRule, index: number): string {
    const tiers = rule.tiers ?? [];
    const metric = (this.metrics[rule.tier_metric ?? ''] ?? '').toLowerCase();
    const max = tiers[index].max;
    const from = index === 0 ? 0 : tiers[index - 1].max + 1;
    if (max === 0) return `0 ${metric}`;
    return from === max ? `${max} ${metric}` : `${from} a ${max} ${metric}`;
  }

  ruleName(id: number): string {
    return this.rules.find((rule) => rule.id === id)?.name ?? 'otro bono';
  }

  openRuleModal(rule?: BonusRule, template?: Template): void {
    const source: Partial<Omit<BonusRule, 'amount'>> & { amount?: number | string } = rule ?? template?.values ?? {};
    const kind: Kind = rule?.kind ?? template?.kind ?? this.tab;
    this.editingId = rule?.id ?? null;

    this.conditions.clear();
    const defaultConditions: BonusCondition[] = kind === 'bonus' ? [{ metric: 'unjustified_lates', operator: '<', value: 3 }] : [];
    const conditions = source.conditions ?? defaultConditions;
    conditions.forEach((condition) => this.addCondition(condition));

    this.tiers.clear();
    (source.tiers ?? []).forEach((tier) => this.addTier(tier));

    this.ruleForm.reset({
      name: source.name ?? '',
      kind,
      benefit_type: source.benefit_type ?? (kind === 'benefit' ? 'food_vouchers' : null),
      period: source.period ?? 'monthly',
      amount_type: source.amount_type ?? 'fixed',
      mode: source.tiers?.length ? 'tiers' : 'single',
      amount: source.amount !== undefined ? Number(source.amount) : 500,
      tier_metric: source.tier_metric ?? 'unjustified_lates',
      conditions,
      tiers: source.tiers ?? [],
      requires_rule_ids: source.requires_rule_ids ?? [],
      scope: source.employee_ids?.length ? 'some' : 'all',
      employee_ids: source.employee_ids ?? [],
      visible_to_employees: source.visible_to_employees ?? true,
      is_active: source.is_active ?? true,
      partial_period: source.partial_period ?? 'prorate',
    });
    this.isRuleModalOpen = true;
  }

  closeRuleModal(): void {
    this.isRuleModalOpen = false;
  }

  addCondition(condition: BonusCondition = { metric: 'unjustified_absences', operator: '=', value: 0 }): void {
    this.conditions.push(
      this.fb.group({
        metric: [condition.metric, Validators.required],
        operator: [condition.operator, Validators.required],
        value: [condition.value, [Validators.required, Validators.min(0)]],
      }),
    );
  }

  removeCondition(index: number): void {
    this.conditions.removeAt(index);
  }

  /** Nuevo escalón: un límite más alto que el último y un monto menor. */
  addTier(tier?: BonusTier): void {
    const last = this.tiers.at(this.tiers.length - 1)?.value as BonusTier | undefined;
    const next = tier ?? { max: last ? last.max + 1 : 0, amount: last ? Math.round(last.amount / 2) : 1000 };
    this.tiers.push(
      this.fb.group({
        max: [next.max, [Validators.required, Validators.min(0)]],
        amount: [next.amount, [Validators.required, Validators.min(0)]],
      }),
    );
  }

  removeTier(index: number): void {
    this.tiers.removeAt(index);
  }

  /** Al pasar a escalones sin ninguno, se proponen dos de ejemplo. */
  onModeChange(): void {
    if (this.ruleForm.value.mode === 'tiers' && !this.tiers.length) {
      this.addTier({ max: 0, amount: 1000 });
      this.addTier({ max: 2, amount: 400 });
    }
  }

  saveRule(): void {
    if (this.ruleForm.invalid) {
      this.ruleForm.markAllAsTouched();
      return;
    }
    const { scope, mode, ...rule } = this.ruleForm.value;
    const useTiers = mode === 'tiers';
    const payload = {
      ...rule,
      id: this.editingId,
      employee_ids: scope === 'some' ? rule.employee_ids : null,
      tiers: useTiers ? rule.tiers : null,
      tier_metric: useTiers ? rule.tier_metric : null,
      amount: useTiers ? 0 : rule.amount,
      benefit_type: rule.kind === 'benefit' ? rule.benefit_type : null,
      requires_rule_ids: rule.requires_rule_ids?.length ? rule.requires_rule_ids : null,
    };
    const done = this.dialog.processing();
    this.nominaService.saveBonusRule(payload).subscribe({
      next: () => {
        done();
        this.isRuleModalOpen = false;
        this.toast.success(rule.name, {
          title: this.editingId ? 'Regla actualizada' : 'Regla creada',
          icon: 'award-fill',
        });
        this.loadRules();
      },
      error: (e) => {
        done();
        this.showServerErrors(e);
      },
    });
  }

  async deleteRule(rule: BonusRule): Promise<void> {
    const dependents = this.rules.filter((other) => other.requires_rule_ids?.includes(rule.id));
    const confirmed = await this.dialog.confirm({
      title: `¿Eliminar "${rule.name}"?`,
      text:
        'Dejará de calcularse en la pre-nómina. Si solo quieres pausarla, edítala y desactívala.' +
        (dependents.length ? ` ${dependents.map((d) => `"${d.name}"`).join(', ')} dejará(n) de exigirla.` : ''),
      confirmText: 'Eliminar regla',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.nominaService.deleteBonusRule(rule.id).subscribe({
      next: () => {
        done();
        this.toast.success(rule.name, { title: 'Regla eliminada', icon: 'trash3' });
        this.loadRules();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.ruleForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.ruleForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('min')) return `El valor mínimo es ${control.errors['min'].min}`;
    return 'Campo inválido';
  }

  /** Toast con el error y, si es 422, el mensaje bajo cada campo. */
  private showServerErrors(e: unknown): void {
    this.toast.error(errorMessage(e));
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [field, messages] of Object.entries(errors ?? {})) {
      const control = this.ruleForm.get(field);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
