import { HttpParams } from '@angular/common/http';

export type QueryParams = Record<string, string | number | boolean | null | undefined>;

/** HttpParams sin los valores vacíos (null, undefined o ''), como hacía ApiService. */
export function toParams(params: QueryParams = {}): HttpParams {
  let result = new HttpParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== null && value !== undefined && value !== '') {
      result = result.set(key, String(value));
    }
  }
  return result;
}
