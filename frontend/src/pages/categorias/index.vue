<script setup>
const router = useRouter()

onMounted(() => {
  router.replace({ name: 'tipos-producto' })
})

definePage({
  meta: {
    permission: 'all',
  },
})
</script>

<template>
  <div />
</template>
