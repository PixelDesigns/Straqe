/** Joins the configured admin prefix and a path, without duplicate slashes. */
export function joinAdminUrl(base: string, path = ''): string {
    return `/${[base, path]
        .map((part) => part.replace(/^\/+|\/+$/g, ''))
        .filter(Boolean)
        .join('/')}`;
}

// ADMIN_PATH differs per installation while the JS build is shared by all of
// them, so the prefix comes from the page instead of the build.
function adminPath(): string {
    if (typeof document === 'undefined') {
        return 'admin';
    }

    return (
        document.querySelector<HTMLMetaElement>('meta[name="admin-path"]')
            ?.content ?? 'admin'
    );
}

const base = adminPath();
const url = (path = ''): string => joinAdminUrl(base, path);

export const urls = {
    dashboard: url(),
    login: url('login'),
    sessionKeep: url('session/keep'),
    logout: url('logout'),
    forgotPassword: url('forgot-password'),
    resetPassword: url('reset-password'),
    confirmPassword: url('user/confirm-password'),
    twoFactorChallenge: url('two-factor-challenge'),
    twoFactorSetup: url('two-factor-setup'),
    twoFactor: url('user/two-factor-authentication'),
    twoFactorConfirm: url('user/confirmed-two-factor-authentication'),
    twoFactorQrCode: url('user/two-factor-qr-code'),
    twoFactorSecretKey: url('user/two-factor-secret-key'),
    twoFactorRecoveryCodes: url('user/two-factor-recovery-codes'),
    profile: url('account/profile'),
    security: url('account/security'),
    password: url('account/password'),
    appearance: url('account/appearance'),
    users: url('users'),
    user: (id: number, action = ''): string => url(`users/${id}/${action}`),
    roles: url('roles'),
    access: url('access'),
    accessExplain: url('access/explain'),
    performance: url('system/performance'),
    performanceAddress: url('system/performance/address'),
    roleCreate: url('roles/create'),
    role: (id: number): string => url(`roles/${id}`),
    roleEdit: (id: number): string => url(`roles/${id}/edit`),
    siteGeneral: url('site/general'),
    siteMail: url('site/mail'),
    siteMailTest: url('site/mail/test'),
    siteMailLook: url('site/mail/look'),
    siteMailPreview: url('site/mail/preview'),
    siteSecurity: url('site/security'),
    health: url('system/health'),
    log: url('system/log'),
    update: url('system/update'),
    updateStep: (step: 'upload' | 'verify' | 'extract' | 'start'): string =>
        url(`system/update/${step}`),
    schema: url('system/schema'),
    modules: url('system/modules'),
    cache: url('system/cache'),
    siteSeo: url('site/seo'),
    redirects: url('site/redirects'),
    redirectsImport: url('site/redirects/import'),
    menus: url('site/menus'),
    shopSettings: url('shop/settings'),
    shopCheckout: url('shop/checkout'),
    shopOrders: url('shop/orders'),
    shopCustomers: url('shop/customers'),
    shopCoupons: url('shop/coupons'),
    shopCoupon: (id: string): string => url(`shop/coupons/${id}`),
    shopImport: url('shop/import'),
    shopPages: url('shop/pages'),
    bookings: url('booking/list'),
    booking: (id: string): string => url(`booking/list/${id}`),
    bookingsExport: url('booking/list/export'),
    bookingServices: url('booking/services'),
    bookingServicesOrder: url('booking/services/order'),
    bookingService: (id: string): string => url(`booking/services/${id}`),
    bookingSessions: (id: string): string =>
        url(`booking/services/${id}/sessions`),
    bookingSession: (id: string): string => url(`booking/sessions/${id}`),
    bookingSettings: url('booking/settings'),
    bookingSettingsPart: (part: string): string =>
        url(`booking/settings/${part}`),
    bookingFeed: url('booking/feed'),
    siteLeads: url('site/leads'),
    siteLeadsGoogleAds: url('site/leads/google-ads'),
    shopImportStatus: (id: string): string => url(`shop/import/${id}`),
    shopProductsExport: url('shop/import/export'),
    shopOrdersExport: (carrier: string): string =>
        url(`shop/orders/export/${carrier}`),
    shopWithdrawals: url('shop/withdrawals'),
    shopWithdrawal: (id: string): string => url(`shop/withdrawals/${id}`),
    shopInvoicing: url('shop/invoicing'),
    shopOrderInvoice: (id: string): string => url(`shop/orders/${id}/invoice`),
    shopOrderDownloads: (id: string): string =>
        url(`shop/orders/${id}/downloads`),
    shopInvoice: (id: string, action: 'cancel' | 'pay' | 'pdf'): string =>
        url(`shop/invoices/${id}/${action}`),
    shopOrder: (id: string): string => url(`shop/orders/${id}`),
    forms: url('forms'),
    form: (id: string): string => url(`forms/${id}`),
    formEdit: (id: string): string => url(`forms/${id}/edit`),
    formSubmissions: (id: string): string => url(`forms/${id}/submissions`),
    formExport: (id: string): string => url(`forms/${id}/submissions/export`),
    submission: (id: string): string => url(`forms/submissions/${id}`),
    integrations: url('site/integrations'),
    payments: url('site/payments'),
    payment: (id: string, action: 'check' | 'refund'): string =>
        url(`payments/${id}/${action}`),
    languages: url('site/languages'),
    languagePrefixes: url('site/languages/prefixes'),
    consent: url('site/consent'),
    analytics: url('site/analytics'),
    social: url('site/social'),
    comments: url('comments'),
    api: url('site/api'),
    backups: url('system/backups'),
    restoreStatus: url('system/restore'),
    jobs: url('system/jobs'),
    pins: url('content-pins'),
    privacy: url('site/privacy'),
    privacyFind: url('site/privacy/find'),
    privacyExport: url('site/privacy/export'),
    privacyErase: url('site/privacy/erase'),
    analyticsCheck: url('site/analytics/check'),
    dashboardAnalytics: url('dashboard/analytics'),
    newsletterLists: (provider: string): string =>
        url(`forms/newsletter/${provider}/lists`),
    menu: (id: string): string => url(`site/menus/${id}`),
    redirect: (id: string): string => url(`site/redirects/${id}`),
    notFound: url('site/not-found'),
    module: (key: string): string => url(`system/modules/${key}`),
    moduleOffer: (key: string): string => url(`system/modules/${key}/offer`),
    moduleType: (key: string): string => url(`system/modules/types/${key}`),
    schemaReindex: url('system/schema/reindex'),
    siteContent: url('site/content'),
    contentLookup: url('content-lookup'),
    contentReplace: url('content-replace'),
    content: (type: string, action = ''): string =>
        url(`content/${type}/${action}`),
    entry: (type: string, id: string, action = ''): string =>
        url(`content/${type}/${id}/${action}`),
    terms: (taxonomy: string): string => url(`taxonomies/${taxonomy}`),
    term: (taxonomy: string, id: string): string =>
        url(`taxonomies/${taxonomy}/${id}`),
    media: url('media'),
    mediaBrowse: url('media/browse'),
    mediaStatus: url('media/status'),
    mediaItem: (id: string, action = ''): string =>
        url(`media/${id}/${action}`),
    mediaMove: url('media/move'),
    mediaDeleteMany: url('media/delete'),
    mediaFolders: url('media/folders'),
    mediaFolder: (id: string): string => url(`media/folders/${id}`),
    mediaUploadStart: url('media/uploads'),
    mediaUploadChunk: (token: string, offset: number): string =>
        `${url(`media/uploads/${token}`)}?offset=${offset}`,
    mediaUploadFinish: (token: string): string =>
        url(`media/uploads/${token}/finish`),
    siteMedia: url('site/media'),
    builder: (type: string, id: string, action = ''): string =>
        url(`builder/${type}/${id}/${action}`),
    eventProgram: (id: string): string => url(`events/${id}/program`),
    entryTemplate: (type: string, id: string): string =>
        url(`entry-template/${type}/${id}`),
    builderMedia: url('builder-media'),
    builderSections: url('builder-sections'),
    builderQueries: url('builder-queries'),
    builderVideoPoster: url('builder-video-poster'),
    builderSample: (templateId: string): string =>
        url(`builder-sample/${templateId}`),
    design: url('design'),
    designExport: url('design/export'),
    designImport: url('design/import'),
    designClass: (id: string): string => url(`design/classes/${id}`),
    install: '/install',
    installDatabase: '/install/database',
    installSite: '/install/site',
    installAccount: '/install/account',
} as const;
