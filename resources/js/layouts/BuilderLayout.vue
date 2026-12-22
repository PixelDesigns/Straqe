<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <!-- The builder uses the whole screen, without the menu of the admin. -->
    <div class="fixed inset-0 flex flex-col overflow-hidden bg-background">
        <slot />
        <ConfirmDialog />
        <Toaster />
    </div>
</template>
