<template>
  <div class="erta-license-page">

    <!-- Yükleniyor -->
    <div v-if="loading" class="erta-license-loading">
      <span class="spinner is-active"></span>
    </div>

    <template v-else>

      <!-- Başlık -->
      <div class="erta-page-header">
        <h2>{{ t('license') }} — {{ status.product_name }}</h2>
      </div>

      <!-- Mesaj -->
      <div
        v-if="message"
        :class="[
          'erta-alert',
          message.type === 'error' ? 'erta-alert--error' : (message.type === 'success' ? 'erta-alert--success' : 'erta-alert--info')
        ]"
      >
        {{ message.text }}
      </div>

      <!-- AKTİF LİSANS -->
      <div v-if="status.is_valid && status.license" class="erta-license-card">
        <div class="erta-license-status erta-license-status--active">
          <span class="dashicons dashicons-yes-alt"></span>
          {{ t('licenseActive') }}
        </div>

        <table class="erta-license-table">
          <tr>
            <th>{{ t('customer') }}</th>
            <td>{{ status.license.customer_name }}</td>
          </tr>
          <tr>
            <th>{{ t('email') }}</th>
            <td>{{ status.license.customer_email }}</td>
          </tr>
          <tr>
            <th>{{ t('plan') }}</th>
            <td>{{ capitalize(status.license.plan) }}</td>
          </tr>
          <tr>
            <th>{{ t('licenseKey') }}</th>
            <td><code>{{ status.license.key }}</code></td>
          </tr>
          <tr>
            <th>{{ t('expires') }}</th>
            <td>{{ status.license.expires_at || t('lifetime') }}</td>
          </tr>
          <tr>
            <th>{{ t('activated') }}</th>
            <td>{{ status.license.activated_at }}</td>
          </tr>
        </table>

        <div class="erta-license-actions">
          <button
            class="button button-secondary"
            :disabled="saving"
            @click="deactivate"
          >
            <span v-if="saving" class="spinner is-active" style="float:none;margin:0 4px 0 0;"></span>
            {{ t('deactivateLicense') }}
          </button>
        </div>
      </div>

      <!-- AKTİF DEĞİL -->
      <div v-else class="erta-license-card">
        <div class="erta-license-status erta-license-status--inactive">
          <span class="dashicons dashicons-warning"></span>
          {{ status.license ? t('licenseInvalid') : t('noActiveLicense') }}
        </div>

        <div class="erta-license-columns">

          <!-- Sol: Anahtarım var -->
          <div class="erta-license-col">
            <h3>{{ t('haveKey') }}</h3>
            <p class="description">{{ t('haveKeyDesc') }}</p>
            <input
              v-model="customerEmail"
              type="email"
              class="regular-text"
              placeholder="you@example.com"
              style="width:100%;margin-bottom:10px;"
              autocomplete="email"
              spellcheck="false"
            />
            <input
              v-model="licenseKey"
              type="text"
              class="regular-text"
              placeholder="XXXX-XXXX-XXXX-XXXX"
              style="width:100%;font-family:monospace;margin-bottom:10px;"
              autocomplete="off"
              spellcheck="false"
              @keyup.enter="activate"
            />
            <button
              class="button button-primary"
              style="width:100%;"
              :disabled="saving || !licenseKey.trim()"
              @click="activate"
            >
              <span v-if="saving" class="spinner is-active" style="float:none;margin:0 4px 0 0;"></span>
              {{ t('activateLicense') }}
            </button>
          </div>

          <!-- Orta -->
          <div class="erta-license-or">{{ t('or') }}</div>

          <!-- Sağ: Satın al -->
          <div v-if="status.purchase_url" class="erta-license-col">
            <h3>{{ t('getLicense') }}</h3>
            <p class="description">{{ t('getLicenseDesc') }}</p>
            <a
              :href="status.purchase_url"
              target="_blank"
              rel="noopener noreferrer"
              class="button button-primary"
              style="width:100%;text-align:center;box-sizing:border-box;"
            >
              {{ t('buyLicense') }}
            </a>
            <p style="font-size:11px;color:#8c8f94;margin:8px 0 0;text-align:center;">
              {{ t('keyByEmail') }}
            </p>
          </div>

        </div>
      </div>

    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';

// ── i18n ──────────────────────────────────────────────────────────────────
const strings = {
  license:          'License',
  licenseActive:    'License Active',
  licenseInvalid:   'License Invalid',
  noActiveLicense:  'No Active License',
  customer:         'Customer',
  email:            'Email',
  plan:             'Plan',
  licenseKey:       'License Key',
  expires:          'Expires',
  lifetime:         'Lifetime',
  activated:        'Activated',
  deactivateLicense:'Deactivate License',
  haveKey:          'I already have a license key',
  haveKeyDesc:      'Enter the key you received by email after purchase.',
  activateLicense:  'Activate License',
  or:               'or',
  getLicense:       'Get a license',
  getLicenseDesc:   'Purchase once — receive your key by email immediately.',
  buyLicense:       'Buy License',
  keyByEmail:       'License key will be sent to your email.',
  ...( window.ertaAdminData?.i18n ?? {} ),
  // Pro'nun admin_head'de inject ettiği çeviriler — en son spread ederek üzerine yazar.
  ...( window.ertaProLicenseI18n ?? {} ),
};
const t = (k) => strings[k] ?? k;

// ── State ─────────────────────────────────────────────────────────────────
const loading    = ref(true);
const saving     = ref(false);
const licenseKey = ref('');
const customerEmail = ref('');
const message    = ref(null);
const status     = ref({
  is_valid:     false,
  license:      null,
  purchase_url: '',
  product_name: 'Pro',
});

const restUrl = window.ertaAdminData?.restUrl ?? '/wp-json/erta/v1/';
const nonce   = window.ertaAdminData?.nonce   ?? '';

// ── API ───────────────────────────────────────────────────────────────────
async function api(path, method = 'GET', body = null) {
  const opts = {
    method,
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce':   nonce,
    },
  };
  if (body) opts.body = JSON.stringify(body);

  const res  = await fetch(restUrl + path, opts);
  const data = await res.json();

  if (! res.ok) {
    throw new Error(data.message ?? 'Request failed');
  }
  return data;
}

async function loadStatus() {
  loading.value = true;
  try {
    status.value = await api('license');
  } catch (e) {
    message.value = { type: 'error', text: e.message };
  } finally {
    loading.value = false;
  }
}

async function activate() {
  if (! licenseKey.value.trim()) return;
  saving.value  = true;
  message.value = null;
  try {
    const res = await api('license/activate', 'POST', {
      license_key: licenseKey.value.trim(),
      customer_email: customerEmail.value.trim(),
    });
    message.value = { type: 'success', text: res.message };
    licenseKey.value = '';
    customerEmail.value = '';
    await loadStatus();
  } catch (e) {
    message.value = { type: 'error', text: e.message };
  } finally {
    saving.value = false;
  }
}

async function deactivate() {
  if (! confirm('Remove this site\'s activation? Pro features will stop working.')) return;
  saving.value  = true;
  message.value = null;
  try {
    const res = await api('license/deactivate', 'POST');
    message.value = { type: 'success', text: res.message };
    await loadStatus();
  } catch (e) {
    message.value = { type: 'error', text: e.message };
  } finally {
    saving.value = false;
  }
}

// ── Helpers ───────────────────────────────────────────────────────────────
function capitalize(str) {
  return str ? str.charAt(0).toUpperCase() + str.slice(1) : '';
}

onMounted(loadStatus);
</script>