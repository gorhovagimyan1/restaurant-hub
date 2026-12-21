<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Eye, EyeOff } from 'lucide-vue-next'

// A password field with a button that shows what was typed. Attributes
// (class, autocomplete, required, id…) go to the <input>.
defineOptions({ inheritAttrs: false })

const model = defineModel({ type: String, default: '' })
const { t } = useI18n()
const visible = ref(false)
</script>

<template>
  <div class="relative">
    <input v-model="model" v-bind="$attrs" :type="visible ? 'text' : 'password'" class="pr-10" />
    <button
      type="button"
      class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-ink-400 transition hover:text-ink-700"
      :aria-label="visible ? t('auth.hidePassword') : t('auth.showPassword')"
      :title="visible ? t('auth.hidePassword') : t('auth.showPassword')"
      :aria-pressed="visible"
      @mousedown.prevent
      @click="visible = !visible"
    >
      <EyeOff v-if="visible" class="h-4 w-4" />
      <Eye v-else class="h-4 w-4" />
    </button>
  </div>
</template>
