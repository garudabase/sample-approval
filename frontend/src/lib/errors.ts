export interface ProblemFieldError {
  field?: string;
  message?: string;
}

export interface ParsedApiError {
  message: string;
  fieldErrors: Record<string, string>;
}

export function parseProblemDetails(payload: unknown, fallback = 'Validation failed.'): ParsedApiError {
  const fieldErrors: Record<string, string> = {};
  if (!payload || typeof payload !== 'object') {
    return { message: fallback, fieldErrors };
  }

  const data = payload as { detail?: unknown; errors?: unknown };
  if (Array.isArray(data.errors)) {
    for (const item of data.errors) {
      if (item && typeof item === 'object') {
        const entry = item as ProblemFieldError;
        if (typeof entry.field === 'string' && entry.field && typeof entry.message === 'string') {
          if (!fieldErrors[entry.field]) {
            fieldErrors[entry.field] = entry.message;
          }
        }
      }
    }
  }

  const hasFieldErrors = Object.keys(fieldErrors).length > 0;
  const message = hasFieldErrors
    ? 'Please fix the highlighted fields below.'
    : typeof data.detail === 'string' && data.detail
      ? data.detail
      : fallback;

  return { message, fieldErrors };
}
