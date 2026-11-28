<template>
    <nav class="surface-panel account-nav" aria-label="用户中心">
        <a v-for="item in links" :key="item.id" :href="item.href"
            :aria-current="active === item.id ? 'page' : undefined">{{ item.label }}</a>
    </nav>
</template>

<script setup>
const props = defineProps({ active: String, username: { type: String, required: true } });
const links = [
    { id: 'profile', label: '个人主页', href: '/user/' + encodeURIComponent(props.username) },
    { id: 'settings', label: '个人设置', href: '/user/settings' },
    { id: 'certification', label: '学号认证', href: '/user/certification' },
    { id: 'bookmarks', label: '我的收藏', href: '/user/bookmarks' },
];
</script>
