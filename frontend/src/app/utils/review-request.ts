import { firstValueFrom } from 'rxjs';
import { EmployeeRequest } from '../models';
import { DialogService } from '../services/dialog.service';
import { SolicitudService } from '../services/solicitud.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from './error-message';
import { REQUEST_TYPE_LABELS } from './labels';

/**
 * Aprobar o rechazar una solicitud, igual en Solicitudes y en el inicio.
 * Rechazar pide motivo (el empleado lo ve): obligatorio salvo para el dueño,
 * la misma regla que valida el backend. true = quedó revisada.
 */
export async function reviewRequest(
  deps: { dialog: DialogService; toast: ToastService; solicitudes: SolicitudService; isOwner: boolean },
  request: EmployeeRequest,
  decision: 'approved' | 'rejected',
): Promise<boolean> {
  const name = `${request.employee?.first_name ?? ''} ${request.employee?.last_name ?? ''}`.trim();
  const type = REQUEST_TYPE_LABELS[request.type] ?? 'Solicitud';
  let notes: string | undefined;

  if (decision === 'rejected') {
    const reason = await deps.dialog.prompt({
      title: 'Rechazar solicitud',
      text: `${type} de ${name}. El empleado verá el motivo.`,
      inputLabel: deps.isOwner ? 'Motivo del rechazo (opcional)' : 'Motivo del rechazo',
      required: !deps.isOwner,
      placeholder: 'Ej. Faltan documentos que lo respalden',
      confirmText: 'Rechazar',
      variant: 'danger',
    });
    if (reason === null) {
      return false;
    }
    notes = reason.trim() || undefined;
  }

  const done = deps.dialog.processing();
  try {
    await firstValueFrom(deps.solicitudes.review(request.id, decision, notes));
    done();
    if (decision === 'approved') {
      deps.toast.success(`${type} de ${name} aprobada.`, { title: 'Solicitud aprobada' });
    } else {
      deps.toast.info(`Se notificará a ${name}.`, { title: 'Solicitud rechazada', icon: 'x-circle-fill' });
    }
    return true;
  } catch (e) {
    done();
    deps.toast.error(errorMessage(e));
    return false;
  }
}
