import 'vuetify/styles'
import { createVuetify } from 'vuetify'
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg'
import { hu } from 'vuetify/locale'

// A Kalenda témája (a _kalenda-design tokenjeiből): teal elsődleges szín, világoskék oldalháttér.
export const vuetify = createVuetify({
  locale: { locale: 'hu', fallback: 'hu', messages: { hu } },
  icons: { defaultSet: 'mdi', aliases, sets: { mdi } },
  theme: {
    defaultTheme: 'kalenda',
    themes: {
      kalenda: {
        dark: false,
        colors: {
          primary: '#086288',
          'primary-darken-1': '#064c6b',
          secondary: '#4d8dba',
          accent: '#97d7ff',
          background: '#f2f9ff',
          surface: '#ffffff',
          'surface-variant': '#eaf4fc',
          'on-surface': '#0a3d57',
          'on-background': '#0a3d57',
          error: '#c62828',
          success: '#1b6e3c',
          warning: '#b86e00',
          info: '#086288',
        },
        variables: {
          'border-color': '#cfe0ee',
          'border-opacity': 1,
          'medium-emphasis-opacity': 0.75,
        },
      },
    },
  },
  // Alapértelmezések: a mostani felület formáihoz igazítva (kerekített, kontúros mezők, nagybetűsítés nélküli gombok)
  defaults: {
    VBtn: { rounded: 'lg', class: 'text-none font-weight-bold', style: 'letter-spacing: 0' },
    VTextField: { variant: 'outlined', density: 'comfortable', color: 'primary', hideDetails: 'auto' },
    VTextarea: { variant: 'outlined', density: 'comfortable', color: 'primary', hideDetails: 'auto' },
    VSelect: { variant: 'outlined', density: 'comfortable', color: 'primary', hideDetails: 'auto' },
    VAutocomplete: { variant: 'outlined', density: 'comfortable', color: 'primary', hideDetails: 'auto' },
    VCheckbox: { color: 'primary', hideDetails: 'auto', density: 'comfortable' },
    VSwitch: { color: 'primary', hideDetails: 'auto', inset: true },
    VRadioGroup: { color: 'primary', hideDetails: 'auto' },
    VCard: { rounded: 'xl', border: true, elevation: 0 },
    VDialog: { maxWidth: 720 },
    VAlert: { rounded: 'lg', variant: 'tonal' },
    VDataTable: { hover: true },
  },
})
