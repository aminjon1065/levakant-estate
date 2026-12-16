/// <reference types="astro/client" />

interface ImportMetaEnv {
  /** Адрес сервера продаж; пусто — сайт без живого наличия. */
  readonly PUBLIC_CRM_API?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
