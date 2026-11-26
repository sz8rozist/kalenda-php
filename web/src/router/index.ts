import { useAuthStore } from '@/stores/auth'
import { useBusinessStore } from '@/stores/business'
import { useStaffPortalStore } from '@/stores/staffPortal'
import { createRouter, createWebHistory } from 'vue-router'

declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    /** Csak vendégeknek (belépés, regisztráció…): bejelentkezve a kezdőoldalra visz. */
    guest?: boolean
    /** Bejelentkezés kell. */
    auth?: boolean
    /** Csak alkalmazotti fiókkal (munkatársi portál). */
    staffOnly?: boolean
    /** Csak platform-adminnak. */
    adminOnly?: boolean
  }
}

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    // Kezdőoldal vendégeknek; a belépett felhasználó a saját kezdőlapjára kerül.
    {
      path: '/',
      component: () => import('@/pages/Landing.vue'),
      meta: { title: 'Időpontfoglalás és vállalkozásirányítás' },
      beforeEnter: () => (useAuthStore().user ? useAuthStore().homePath : true),
    },
    { path: '/aszf', component: () => import('@/pages/legal/Aszf.vue'), meta: { title: 'Általános Szerződési Feltételek' } },
    { path: '/adatkezeles', component: () => import('@/pages/legal/Privacy.vue'), meta: { title: 'Adatkezelési tájékoztató' } },
    { path: '/suti', component: () => import('@/pages/legal/Cookies.vue'), meta: { title: 'Süti-tájékoztató' } },
    { path: '/impresszum', component: () => import('@/pages/legal/Impressum.vue'), meta: { title: 'Impresszum' } },
    {
      path: '/',
      component: () => import('@/layouts/AuthLayout.vue'),
      meta: { guest: true },
      children: [
        { path: 'login', component: () => import('@/pages/auth/Login.vue'), meta: { title: 'Belépés' } },
        { path: 'register', component: () => import('@/pages/auth/Register.vue'), meta: { title: 'Regisztráció' } },
        { path: 'forgot-password', component: () => import('@/pages/auth/ForgotPassword.vue'), meta: { title: 'Elfelejtett jelszó' } },
        { path: 'reset-password/:token', component: () => import('@/pages/auth/ResetPassword.vue'), meta: { title: 'Új jelszó' } },
      ],
    },
    // Beágyazott foglalási widget (iframe a vállalkozó weboldalán): keret nélküli elrendezés
    {
      path: '/embed',
      component: () => import('@/layouts/EmbedLayout.vue'),
      children: [
        { path: ':slug/confirmation/:token', component: () => import('@/pages/public/Confirmation.vue'), meta: { title: 'Foglalás sikeres' } },
        { path: ':slug', component: () => import('@/pages/public/Booking.vue'), meta: { title: 'Időpontfoglalás' } },
      ],
    },
    // „Foglalásaim”: e-mailben kapott linkkel a vendég összes foglalása
    {
      path: '/foglalasaim',
      component: () => import('@/layouts/PublicLayout.vue'),
      children: [
        { path: '', component: () => import('@/pages/public/MyBookings.vue'), meta: { title: 'Foglalásaim' } },
        { path: ':token', component: () => import('@/pages/public/MyBookingsList.vue'), meta: { title: 'Foglalásaim' } },
      ],
    },
    // Nyilvános foglalási oldalak (bejelentkezés nélkül): a levelekben kiküldött linkek ugyanezek, mint a korábbi felületeken.
    {
      path: '/booking',
      component: () => import('@/layouts/PublicLayout.vue'),
      children: [
        { path: 'manage/:token', component: () => import('@/pages/public/Manage.vue'), meta: { title: 'Foglalás kezelése' } },
        { path: 'cancel/:token', component: () => import('@/pages/public/Cancel.vue'), meta: { title: 'Foglalás lemondása' } },
        { path: 'cancelled/:token', component: () => import('@/pages/public/Cancel.vue'), meta: { title: 'Foglalás lemondva' } },
        { path: 'waitlist/remove/:token', component: () => import('@/pages/public/WaitlistRemoved.vue'), meta: { title: 'Leiratkoztál' } },
        { path: ':slug/confirmation/:token', component: () => import('@/pages/public/Confirmation.vue'), meta: { title: 'Foglalás sikeres' } },
        { path: ':slug', component: () => import('@/pages/public/Booking.vue'), meta: { title: 'Időpontfoglalás' } },
      ],
    },
    {
      path: '/utalvany/:uuid',
      component: () => import('@/layouts/PublicLayout.vue'),
      children: [{ path: '', component: () => import('@/pages/public/Voucher.vue'), meta: { title: 'Bérlet / utalvány' } }],
    },
    {
      path: '/velemeny/:token',
      component: () => import('@/layouts/PublicLayout.vue'),
      children: [{ path: '', component: () => import('@/pages/public/ReviewPage.vue'), meta: { title: 'Milyen volt?' } }],
    },
    { path: '/business/setup', component: () => import('@/pages/business/Setup.vue'), meta: { auth: true, title: 'Vállalkozás létrehozása' } },
    {
      path: '/business/:businessId',
      component: () => import('@/layouts/BusinessLayout.vue'),
      meta: { auth: true },
      children: [
        { path: '', redirect: { name: 'dashboard' } },
        { path: 'dashboard', name: 'dashboard', component: () => import('@/pages/business/Dashboard.vue'), meta: { title: 'Irányítópult' } },
        { path: 'profile', name: 'profile', component: () => import('@/pages/business/Profile.vue'), meta: { title: 'Fiókbeállítások' } },
        { path: 'feedback', component: () => import('@/components/FeedbackPanel.vue'), meta: { title: 'Hiba- és igénybejelentés' } },
        {
          path: 'settings',
          component: () => import('@/pages/business/settings/Settings.vue'),
          children: [
            { path: '', redirect: (to) => `${to.path.replace(/\/$/, '')}/edit` },
            { path: 'edit', component: () => import('@/pages/business/settings/SettingsEdit.vue'), meta: { title: 'Vállalkozás adatai' } },
            { path: 'booking-page', component: () => import('@/pages/business/settings/SettingsBookingPage.vue'), meta: { title: 'Foglalási oldal' } },
            { path: 'mode', component: () => import('@/pages/business/settings/SettingsMode.vue'), meta: { title: 'Üzemmód' } },
          ],
        },
        { path: 'policy', component: () => import('@/pages/business/Policy.vue'), meta: { title: 'Lemondási szabályok' } },
        { path: 'hours', component: () => import('@/pages/business/Hours.vue'), meta: { title: 'Nyitvatartás' } },
        { path: 'calendar', component: () => import('@/pages/business/calendar/Calendar.vue'), meta: { title: 'Naptár' } },
        { path: 'appointments/create', component: () => import('@/pages/business/calendar/AppointmentCreate.vue'), meta: { title: 'Foglalás felvitele' } },
        { path: 'appointments/:appointmentId', component: () => import('@/pages/business/calendar/AppointmentShow.vue'), meta: { title: 'Foglalás részletei' } },
        { path: 'waitlist', component: () => import('@/pages/business/Waitlist.vue'), meta: { title: 'Várólista' } },
        { path: 'reviews', component: () => import('@/pages/business/Reviews.vue'), meta: { title: 'Vélemények' } },
        { path: 'leaves', component: () => import('@/pages/business/Leaves.vue'), meta: { title: 'Szabadságok' } },
        { path: 'calendar/breaks', component: () => import('@/pages/business/Breaks.vue'), meta: { title: 'Szünetek' } },
        { path: 'services', component: () => import('@/pages/business/services/ServiceList.vue'), meta: { title: 'Szolgáltatások' } },
        { path: 'services/create', component: () => import('@/pages/business/services/ServiceForm.vue'), meta: { title: 'Új szolgáltatás' } },
        { path: 'services/addons', component: () => import('@/pages/business/services/ServiceAddons.vue'), meta: { title: 'Kiegészítők' } },
        { path: 'services/:serviceId/edit', component: () => import('@/pages/business/services/ServiceForm.vue'), meta: { title: 'Szolgáltatás szerkesztése' } },
        { path: 'group-sessions', component: () => import('@/pages/business/groups/GroupSessions.vue'), meta: { title: 'Csoportos alkalmak' } },
        { path: 'group-sessions/create', component: () => import('@/pages/business/groups/GroupSessionCreate.vue'), meta: { title: 'Új alkalom' } },
        { path: 'group-sessions/:sessionId', component: () => import('@/pages/business/groups/GroupSessionShow.vue'), meta: { title: 'Alkalom részletei' } },
        { path: 'resources', component: () => import('@/pages/business/resources/ResourceList.vue'), meta: { title: 'Pályák és termek' } },
        { path: 'resources/create', component: () => import('@/pages/business/resources/ResourceForm.vue'), meta: { title: 'Új pálya / terem' } },
        { path: 'resources/:staffId/edit', component: () => import('@/pages/business/resources/ResourceForm.vue'), meta: { title: 'Pálya / terem szerkesztése' } },
        { path: 'loyalty', component: () => import('@/pages/business/Loyalty.vue'), meta: { title: 'Hűségprogram' } },
        { path: 'campaigns', component: () => import('@/pages/business/campaigns/CampaignList.vue'), meta: { title: 'Kampányok' } },
        { path: 'campaigns/create', component: () => import('@/pages/business/campaigns/CampaignForm.vue'), meta: { title: 'Új kampány' } },
        { path: 'campaigns/:campaignId', component: () => import('@/pages/business/campaigns/CampaignForm.vue'), meta: { title: 'Kampány' } },
        { path: 'passes', component: () => import('@/pages/business/passes/Passes.vue'), meta: { title: 'Bérletek és utalványok' } },
        { path: 'register', component: () => import('@/pages/business/finance/Register.vue'), meta: { title: 'Pénztár' } },
        { path: 'expenses', component: () => import('@/pages/business/finance/Expenses.vue'), meta: { title: 'Kiadások' } },
        { path: 'products', component: () => import('@/pages/business/inventory/Products.vue'), meta: { title: 'Termékek' } },
        { path: 'purchasing', component: () => import('@/pages/business/inventory/Purchasing.vue'), meta: { title: 'Beszerzés' } },
        { path: 'timesheet', component: () => import('@/pages/business/finance/Timesheet.vue'), meta: { title: 'Munkaidő és bér' } },
        { path: 'payment-settings', component: () => import('@/pages/business/finance/PaymentSettings.vue'), meta: { title: 'Online fizetés' } },
        { path: 'subscription', component: () => import('@/pages/business/Subscription.vue'), meta: { title: 'Előfizetés' } },
        { path: 'subscription/success', component: () => import('@/pages/business/Subscription.vue'), meta: { title: 'Előfizetés' } },
        { path: 'embed', component: () => import('@/pages/business/Embed.vue'), meta: { title: 'Beágyazás' } },
        { path: 'calendar-sync', component: () => import('@/pages/business/CalendarSync.vue'), meta: { title: 'Naptár-szinkron' } },
        { path: 'quotes', component: () => import('@/pages/business/finance/Quotes.vue'), meta: { title: 'Árajánlatok' } },
        { path: 'invoices', component: () => import('@/pages/business/finance/Invoices.vue'), meta: { title: 'Számlák' } },
        { path: 'invoicing', component: () => import('@/pages/business/finance/InvoicingSettings.vue'), meta: { title: 'Számlázási beállítások' } },
        { path: 'reports/payouts', component: () => import('@/pages/business/finance/Payouts.vue'), meta: { title: 'Stripe-kifizetések' } },
        { path: 'reports/cashflow', component: () => import('@/pages/business/finance/Cashflow.vue'), meta: { title: 'Cash-flow' } },
        { path: 'reports/accounting', component: () => import('@/pages/business/finance/AccountingReport.vue'), meta: { title: 'Könyvelői riport' } },
        { path: 'activity-log', component: () => import('@/pages/business/ActivityLog.vue'), meta: { title: 'Tevékenységnapló' } },
        { path: 'customers', component: () => import('@/pages/business/customers/CustomerList.vue'), meta: { title: 'Ügyfelek' } },
        { path: 'customers/:customerId', component: () => import('@/pages/business/customers/CustomerShow.vue'), meta: { title: 'Ügyfél' } },
        { path: 'staff', component: () => import('@/pages/business/staff/StaffList.vue'), meta: { title: 'Munkatársak' } },
        { path: 'staff/create', component: () => import('@/pages/business/staff/StaffForm.vue'), meta: { title: 'Új munkatárs' } },
        { path: 'staff/:staffId/edit', component: () => import('@/pages/business/staff/StaffForm.vue'), meta: { title: 'Munkatárs szerkesztése' } },
        { path: 'staff/:staffId/hours', component: () => import('@/pages/business/staff/StaffHours.vue'), meta: { title: 'Munkaidő' } },
        { path: 'staff/:staffId/services', component: () => import('@/pages/business/staff/StaffServices.vue'), meta: { title: 'Szolgáltatások' } },
      ],
    },
    // Munkatársi portál: az alkalmazotti fiók csak a saját foglalásait, szabadságait és munkaidejét látja.
    {
      path: '/staff',
      component: () => import('@/layouts/StaffLayout.vue'),
      meta: { auth: true, staffOnly: true },
      children: [
        { path: '', component: () => import('@/pages/staff/Dashboard.vue'), meta: { title: 'Munkatársi portál' } },
        { path: 'calendar', component: () => import('@/pages/staff/Calendar.vue'), meta: { title: 'Naptáram' } },
        { path: 'leave-requests', component: () => import('@/pages/staff/LeaveRequests.vue'), meta: { title: 'Szabadság' } },
        { path: 'timesheet', component: () => import('@/pages/staff/Timesheet.vue'), meta: { title: 'Munkaidőm' } },
        { path: 'profile', component: () => import('@/pages/staff/Profile.vue'), meta: { title: 'Profilom' } },
        { path: 'feedback', component: () => import('@/components/FeedbackPanel.vue'), meta: { title: 'Hiba- és igénybejelentés' } },
      ],
    },
    // Platform-admin (is_admin)
    {
      path: '/admin',
      component: () => import('@/layouts/AdminLayout.vue'),
      meta: { auth: true, adminOnly: true },
      children: [
        { path: '', component: () => import('@/pages/admin/Dashboard.vue'), meta: { title: 'Platform áttekintés' } },
        { path: 'businesses', component: () => import('@/pages/admin/Businesses.vue'), meta: { title: 'Vállalkozások' } },
        { path: 'appointments', component: () => import('@/pages/admin/Appointments.vue'), meta: { title: 'Foglalások' } },
        { path: 'feedback', component: () => import('@/pages/admin/FeedbackReports.vue'), meta: { title: 'Bejelentések' } },
        { path: 'profile', component: () => import('@/pages/business/Profile.vue'), meta: { title: 'Fiókbeállítások' } },
      ],
    },
    { path: '/:pathMatch(.*)*', component: () => import('@/pages/NotFound.vue'), meta: { title: 'Nem található' } },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.load()

  const needsAuth = to.matched.some((r) => r.meta.auth)
  if (needsAuth && !auth.user) {
    return { path: '/login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } }
  }
  if (to.matched.some((r) => r.meta.guest) && auth.user) {
    return auth.homePath
  }

  if (auth.user && to.matched.some((r) => r.meta.adminOnly) && !auth.user.roles.admin) return auth.homePath

  // A munkatársi portál csak az alkalmazotti fiókoknak való; a portál közös állapotát (profil, csomag) itt töltjük be.
  if (auth.user && to.matched.some((r) => r.meta.staffOnly)) {
    if (!auth.user.roles.staff) return auth.homePath
    try {
      await useStaffPortalStore().load()
    } catch {
      return auth.homePath
    }
  }

  // Egy vállalkozó csak a saját vállalkozását látja (az admin bármelyiket).
  const businessId = to.params.businessId
  if (auth.user && businessId && !auth.user.roles.admin && String(auth.user.business?.id) !== String(businessId)) {
    return auth.homePath
  }

  // A vállalkozás adatlapja (név, csomag, szabályzat…) az oldalak közös állapota.
  if (auth.user && businessId) {
    try {
      await useBusinessStore().load(String(businessId))
    } catch {
      return auth.homePath
    }
  }
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} – Kalenda` : 'Kalenda – Időpontfoglalás és vállalkozásirányítás'
})
