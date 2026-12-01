interface LegacyLibraryEntry {
  id: string;
  codigo?: string | null;
  fuente?: string | null;
  link_url?: string | null;
  download_url?: string | null;
  sharepoint_url?: string | null;
  fecha_publicacion?: string | null;
  categoria_id?: string | null;
  departamento_id?: string | null;
  visibilidad?: string;
  bloqueado?: boolean;
  categoria?: {
    id: string;
    nombre: string;
    codigo: string;
    color?: string | null;
    icono?: string | null;
  } | null;
  created_at?: string;
  updated_at?: string;
}

export interface LegacyLibraryArticle extends LegacyLibraryEntry {
  titulo: string;
  descripcion?: string | null;
  autor?: string | null;
  estado?: string | null;
  enlace?: string | null;
  fecha_recepcion?: string | null;
}

export interface LegacyLibraryReport extends LegacyLibraryEntry {
  nombre_indicador: string;
  descripcion_indicador?: string | null;
  autores?: string[] | string | null;
  ficha_indicador?: string | null;
}
