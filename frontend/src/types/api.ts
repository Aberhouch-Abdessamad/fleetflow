export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
}

export interface Paginated<T> {
  data: T[];
  meta: PaginationMeta;
}

export interface ApiItem<T> {
  data: T;
  message?: string;
}

export interface ApiMessage {
  message: string;
}

/** Normalised error thrown by the API client. */
export interface ApiErrorShape {
  status: number;
  message: string;
  code: string;
  errors: Record<string, string[]>;
}

export interface ListParams {
  page?: number;
  per_page?: number;
  search?: string;
  sort?: string;
  [filter: string]: string | number | boolean | undefined;
}
