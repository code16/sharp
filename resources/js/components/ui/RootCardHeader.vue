<script setup lang="ts">
import StickyTop from "@/components/StickyTop.vue";
import { CardHeader } from "@/components/ui/card";

defineProps<{
    collapsed?: boolean,
}>();

</script>

<template>
    <StickyTop class="group top-[calc(3.5rem-2px)] -mt-[2px] @[87rem]:-mx-px data-stuck:z-10 px-0!" :class="{
        'mb-1': !collapsed,
    }">
        <CardHeader class="px-4 @3xl:px-6 relative border-t group-data-stuck:rounded-none @[87rem]:border-x @[87rem]:rounded-t-lg group-data-[stuck]:shadow-b-md transition-shadow border-b-0 backdrop-blur-sm bg-card/90 print:backdrop-blur-none print:px-0 print:rounded-none print:border-x-0" :class="{ ' @[87rem]:rounded-b-lg': collapsed }">
            <slot />
        </CardHeader>
    </StickyTop>
</template>
