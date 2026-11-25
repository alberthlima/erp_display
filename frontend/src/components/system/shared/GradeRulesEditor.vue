<script setup>
import { GRADE_COLORS } from '@/utils/schema'

const props = defineProps({
  modelValue: { type: Array, required: true },
})
</script>

<template>
  <VCard variant="outlined" class="pa-4 bg-var-theme-background">
    <div class="d-flex align-center gap-2 mb-1">
      <VIcon icon="ri-shield-check-line" size="20" color="primary" />
      <span class="text-subtitle-2 font-weight-bold">Reglas por grado físico (CAT) para este tipo de producto</span>
    </div>
    <div class="text-caption text-medium-emphasis mb-3">
      La garantía y la publicación web pueden cambiar según el tipo de equipo. Solo los CAT publicados salen a la Web / IA de ventas.
    </div>

    <VRow
      v-for="rule in props.modelValue"
      :key="rule.grade"
      dense
      class="align-center mb-1"
    >
      <VCol cols="12" sm="2">
        <VChip :color="GRADE_COLORS[rule.grade]" variant="flat" class="font-weight-bold">
          CAT {{ rule.grade }}
        </VChip>
      </VCol>
      <VCol cols="12" sm="5">
        <VTextField
          v-model="rule.name"
          label="Descripción"
          density="compact"
          hide-details="auto"
        />
      </VCol>
      <VCol cols="6" sm="2">
        <VTextField
          v-model.number="rule.warranty_months"
          label="Garantía"
          type="number"
          min="0"
          max="120"
          suffix="meses"
          density="compact"
          hide-details="auto"
        />
      </VCol>
      <VCol cols="6" sm="3">
        <VSwitch
          v-model="rule.publish_web"
          label="Publicar en Web / IA"
          color="success"
          density="compact"
          hide-details
        />
      </VCol>
    </VRow>
  </VCard>
</template>
