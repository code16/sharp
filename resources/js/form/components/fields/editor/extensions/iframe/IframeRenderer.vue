<script setup lang="ts">
    import { computed } from "vue";
    import { sanitizeIframeAttributes } from "./sanitizeIframe";

    const props = defineProps<{
        attributes: { [key: string]: string } | null | undefined,
    }>();

    // Attributes are always re-sanitized here so that no unsafe attribute (on*, srcdoc, javascript: src...)
    // can reach the DOM, whatever the source (dialog input, paste, stored content, programmatic setContent)
    const safeAttributes = computed(() => ({
        referrerpolicy: 'strict-origin-when-cross-origin',
        loading: 'lazy',
        ...sanitizeIframeAttributes(props.attributes),
    }));
</script>

<template>
    <iframe v-bind="safeAttributes"></iframe>
</template>
