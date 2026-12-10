// Presentation-only translation; backend messages and canonical values stay unchanged.
const messages: Record<string, string> = {
  'Email already registered.': 'Email already registered.',
  'User changed. Reload before saving.': 'User changed. Reload before saving.',
  'You cannot change your own membership.': 'You cannot change your own membership.',
  'At least one active administrator is required.': 'At least one active administrator is required.',
  'Current password is incorrect.': 'Current password is incorrect.',
  'Account changed. Sign in again.': 'Account changed. Sign in again.',
  'Password must contain 12 to 72 bytes.': 'Password must contain 12 to 72 bytes.',
  'Select an active offerer.': 'Select an active offerer.',
  'Ownership changed. Reload before assigning.': 'Ownership changed. Reload before assigning.',

  'CSRF inválido.': 'Your security session expired. Sign in again.',
  'Origen no permitido.': 'This request is not allowed. Open the application from its original link.',
  'El estado de la solicitud no permite esta acción.': 'This action is unavailable in the current application status.',
  'El registro cambió. Recarga antes de guardar.': 'The application changed. Reload before saving.',
  'No tienes el bloqueo de edición.': 'Your editing session is no longer active.',
  'Otra persona o pestaña está editando.': 'Another person or tab is editing this application.',
  'No puedes liberar el bloqueo de otra pestaña.': 'Another tab owns this editing session.',
  'Sesión requerida o vencida.': 'Your session expired. Sign in again.',
  'Credenciales inválidas.': 'The email address or password is incorrect.',
  'Enlace inválido o vencido.': 'This link is invalid or has expired. Request a new link from your officer.',
  'Demasiados intentos. Inténtalo más tarde.': 'Too many attempts. Try again later.',
  'Solicitud no encontrada.': 'Application not found.',
  'Acción exclusiva del Oficial.': 'Only an officer can perform this action.',
  'Solo el Solicitante puede firmar.': 'Only the applicant can sign this application.',
  'Faltan respuestas aplicables.': 'Complete all applicable questions before enabling signature.',
  'Debes aceptar la declaración.': 'Accept the declaration before signing.',
  'Firma inválida o demasiado grande.': 'The signature is invalid or too large. Clear it and try again.',
  'Se requiere una firma PNG de dimensiones válidas.': 'The signature size is invalid. Clear it and try again.',
  'Firma PNG inválida.': 'The signature could not be read. Clear it and try again.',
  'La firma está vacía.': 'Draw your signature before continuing.',
  'PDF no disponible.': 'The PDF is not available.',
  'No se pudo verificar la integridad del PDF.': 'The PDF could not be verified. Contact your officer.',
  'Correo inválido.': 'Enter a valid email address.',
  'Texto inválido.': 'Enter a valid value.',
  'Tipo de dato inválido.': 'Enter a valid value for this field.',
  'Opción inválida.': 'Select a valid option.',
  'Campo desconocido.': 'This field is not supported. Reload the form.',
  'Máximo técnico: 200 filas por tabla.': 'Each table supports up to 200 records.',
  'Texto inválido o superior a 50.000 caracteres.': 'Use plain text with no more than 50,000 characters.',
  'Formato inválido.': 'Enter a value in the required format.',
  'Fecha inválida.': 'Enter a valid date.',
  'Número inválido.': 'Enter a valid non-negative number.',
  'Estado de búsqueda inválido.': 'Select a valid application status.',
  'Base de datos ocupada. Reintenta.': 'The service is busy. Try again shortly.',
};
export function serverMessage(status: number, original?: string): string {
  if (original && messages[original]) return messages[original];
  if (status === 401) return 'Your session expired. Sign in again.';
  if (status === 403) return 'You do not have permission to perform this action.';
  if (status === 404) return 'The requested resource is not available.';
  if (status === 409) return 'The application changed. Reload before continuing.';
  if (status === 413) return 'The submitted data is too large. Reduce its size and try again.';
  if (status === 422) return 'Check the entered values and try again.';
  if (status === 429 || status === 503) return 'The service is busy. Try again shortly.';
  return 'Unable to complete the request. Try again.';
}
