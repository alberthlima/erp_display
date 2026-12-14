<script setup>
const router = useRouter()

onMounted(() => {
  router.replace({ name: 'tipos-producto' })
})

definePage({
  meta: {
    permission: 'listar_categoria',
  },
})
</script>

<template>
  <div />
</template>
