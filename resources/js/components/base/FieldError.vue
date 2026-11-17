<script setup lang="ts">
defineProps<{ message?: string | null; id?: string }>();
</script>

<template>
    <p v-if="message" :id="id" class="text-sm text-danger" role="alert">
        {{ message }}
    </p>
</template>
