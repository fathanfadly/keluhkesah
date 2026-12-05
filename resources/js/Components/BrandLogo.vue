<script setup>
defineProps({
    sizeClass: {
        type: String,
        default: 'h-9 w-9',
    },
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 100 100"
        fill="none"
        :class="['shrink-0 shadow-xs', sizeClass]"
        aria-hidden="true"
    >
        <rect width="100" height="100" rx="22" fill="#061912" />
        <g fill="#EFE7D6">
            <path
                d="M 41.00 26.50 L 51.47 26.50 L 29.38 48.59 Q 27.97 50.00 29.38 51.41 L 49.50 71.53 L 55.53 65.51 L 60.76 70.74 L 58.00 73.50 L 41.00 73.50 L 21.39 53.89 Q 17.50 50.00 21.39 46.11 Z"
            />
            <path
                d="M 55.71 26.50 L 55.80 26.50 Q 58.00 26.50 59.56 28.06 L 77.61 46.11 Q 81.50 50.00 77.61 53.89 L 70.24 61.26 L 65.01 56.03 L 69.62 51.41 Q 71.03 50.00 69.62 48.59 L 51.62 30.59 Z"
            />
            <path d="M 47.87 43.13 L 78.23 73.50 L 67.77 73.50 L 42.63 48.37 Z" />
        </g>
    </svg>
</template>
