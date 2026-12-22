import { loadLanguage } from '@/lib/i18n';

// The tests read the Hungarian texts, as the admin does by default.
await loadLanguage('hu');
