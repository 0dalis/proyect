// Autoprueba del lector de la carga masiva: npx esbuild src/app/utils/employee-import.check.ts --bundle --platform=node | node
import { importTemplate, looksLikeText, parseEmployeeImport, parseSalary } from './employee-import';

const catalogs = {
  offices: [{ id: 1, name: 'Centro' }, { id: 2, name: 'Norte' }],
  areas: [{ id: 5, name: 'Área de Caja' }],
  shifts: [{ id: 9, name: 'Matutino', office_id: 1 }],
};
let failed = 0;
const check = (name: string, ok: boolean) => { if (!ok) { failed++; console.error('FALLA:', name); } };

// Encabezado en otro orden, acentos/mayúsculas en catálogos: fila completa
const [ana] = parseEmployeeImport(
  'Apellidos,Nombre,Oficina,Turno,Area,Tipo,Ingreso,Sueldo\nLópez,Ana,centro,MATUTINO,area de caja,Planta,15/03/2019,Q:4750',
  catalogs, '2026-12-04');
check('fila completa', ana.complete && !ana.errors.length);
check('ids', ana.row.office_id === 1 && ana.row.shift_id === 9 && ana.row.area_id === 5);
check('ingreso', ana.row.hired_on === '2019-03-15');
check('quincenal', ana.row.salary_period === 'biweekly' && ana.row.salary === 4750);

// Sin encabezado (pegado de Excel), formato viejo de 3 columnas: queda por organizar
const [beto] = parseEmployeeImport('Beto\tRuiz\tD:450', catalogs);
check('formato viejo', !beto.errors.length && !beto.complete && beto.row.salary_period === 'daily');

// Rechazos
const bad = (text: string) => parseEmployeeImport('Nombre,Apellidos,Puesto,Ingreso,Oficina,Turno,Correo\n' + text, catalogs, '2026-12-04')[0].errors.length > 0;
check('fórmula =', bad('=HYPERLINK("x"),Ruiz,,,,,'));
check('fórmula @', bad('Ana,Ruiz,@SUM(1),,,,'));
check('fórmula -', bad('Ana,Ruiz,-2+3,,,,'));
check('script', bad('<script>,Ruiz,,,,,'));
check('control', bad('Ana,Ru\u0007iz,,,,,'));
check('fecha futura', bad('Ana,Ruiz,,01/01/2999,,,'));
check('31 de febrero', bad('Ana,Ruiz,,31/02/2020,,,'));
check('oficina inexistente', bad('Ana,Ruiz,,,Sur,,'));
check('turno de otra oficina', bad('Ana,Ruiz,,,Norte,Matutino,'));
check('correo inválido', bad('Ana,Ruiz,,,,,no-es-correo'));
check('correo repetido', parseEmployeeImport('Ana\tRuiz\t\t\t\ta@b.com\nEva\tSol\t\t\t\tA@b.com', catalogs)[1].errors.length > 0);
check('sueldo anual', !!parseSalary('A:100').error);
check('sueldo enorme', !!parseSalary('M:99999999').error);

// Archivos binarios
check('texto ok', looksLikeText('Nombre,Apellidos\nAna,López'));
check('NUL', !looksLikeText('PK\u0003\u0004\u0000\u0000xl/workbook.xml'));
check('binario', !looksLikeText('\u0001\u0002\u0003\u0004\u0005'.repeat(50)));

// La plantilla se vuelve a leer sin errores
const template = parseEmployeeImport(importTemplate(catalogs), catalogs, '2026-12-04');
check('plantilla', template.length === 3 && template.every((l) => !l.errors.length) && template[0].complete);

if (failed) throw new Error(`${failed} fallas en el lector de carga masiva`);
console.log('OK: lector de carga masiva');
