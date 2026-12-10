export interface Installation {
  name: string; provider: string; brand_mark: string;
  locale: string; language: string; timezone: string; base_path: string;
  capabilities: Record<string, boolean>;
}
export let installation: Installation = {
  name: 'M17 Forms', provider: 'Orange Digital', brand_mark: 'M',
  locale: 'en-GB', language: 'en', timezone: 'UTC', base_path: '', capabilities: {},
};
export function configureInstallation(value: Installation) {
  installation = value;
  document.title = `${value.name} · ${value.provider}`;
  document.documentElement.lang = value.language;
}
