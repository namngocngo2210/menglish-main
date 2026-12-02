<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import PortalTopHeader from './PortalTopHeader.vue';
import PortalBottomNav from './PortalBottomNav.vue';

defineOptions({
    layout: {
        title: 'Ôn tập ME kỳ 1',
        workspaceTabs: false,
    },
});

const props = defineProps({
    grade: {
        type: Number,
        default: 1,
    },
    resources: {
        type: Array,
        default: () => [],
    },
});

const grades = [1, 2, 3, 4, 5];

const activeGrade = computed(() => {
    const parsed = Number(props.grade);
    return grades.includes(parsed) ? parsed : 1;
});

const resourceCount = computed(() => props.resources.length);

const audioErrors = ref({});
const audioElements = ref({});

watch(
    () => props.grade,
    () => {
        audioErrors.value = {};
    }
);

function formatExamNumber(examNumber) {
    return String(examNumber ?? '').padStart(2, '0');
}

function buildDownloadUrl(pdfUrl) {
    if (!pdfUrl) {
        return '#';
    }
    return pdfUrl.includes('?') ? `${pdfUrl}&download=1` : `${pdfUrl}?download=1`;
}

function setAudioRef(id, el) {
    if (el) {
        audioElements.value[id] = el;
    } else {
        delete audioElements.value[id];
    }
}

function markAudioError(id) {
    audioErrors.value = { ...audioErrors.value, [id]: true };
}

function clearAudioError(id) {
    if (!audioErrors.value[id]) {
        return;
    }
    const next = { ...audioErrors.value };
    delete next[id];
    audioErrors.value = next;
}

function retryAudio(id) {
    clearAudioError(id);
    const el = audioElements.value[id];
    if (el && typeof el.load === 'function') {
        el.load();
    }
}
</script>

<template>
    <div
        class="relative mx-auto my-4 flex max-w-[430px] flex-col overflow-hidden rounded-3xl border border-surface-container-highest bg-surface-container-low pb-24 shadow-sm md:max-w-4xl md:pb-6"
    >
        <PortalTopHeader
            title="Ôn tập ME kỳ 1"
            show-back
            :back-url="route('portal.student.practice')"
        />

        <div class="w-full flex-1 space-y-4 p-4">
            <UiAlert type="info">
                <p class="text-sm leading-relaxed text-on-surface">
                    Đây là tài liệu tự luyện gồm đề PDF gốc và file nghe (Listening) của chương trình ME kỳ 1.
                    Hệ thống không chấm điểm trực tuyến, không lưu kết quả và không kèm đáp án.
                </p>
            </UiAlert>

            <section aria-labelledby="me-grade-heading" class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="me-grade-heading" class="text-sm font-semibold text-on-surface">
                        Chọn khối lớp
                    </h2>
                    <p class="text-xs font-medium text-on-surface-variant" aria-live="polite">
                        {{ resourceCount }} đề hiện có
                    </p>
                </div>

                <nav aria-label="Chọn khối lớp ôn tập ME" class="grid grid-cols-5 gap-2">
                    <Link
                        v-for="g in grades"
                        :key="g"
                        :href="route('portal.student.me-practice', { grade: g })"
                        preserve-scroll
                        :aria-current="g === activeGrade ? 'page' : undefined"
                        :class="[
                            'inline-flex min-h-11 items-center justify-center rounded-xl border px-2 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2',
                            g === activeGrade
                                ? 'border-primary bg-primary text-white'
                                : 'border-outline-variant bg-surface-container-lowest text-on-surface hover:border-primary hover:text-primary',
                        ]"
                    >
                        Lớp {{ g }}
                    </Link>
                </nav>
            </section>

            <UiEmptyState
                v-if="resourceCount === 0"
                icon="menu_book"
                :title="`Chưa có đề ôn tập ME cho lớp ${activeGrade}`"
                description="Hiện chưa có cặp đề PDF và file nghe nào được đăng cho khối lớp này. Bạn có thể chọn khối lớp khác hoặc quay lại sau."
            />

            <section
                v-else
                aria-label="Danh sách đề ôn tập ME"
                class="grid grid-cols-1 gap-4 md:grid-cols-2"
            >
                <article
                    v-for="resource in resources"
                    :key="resource.id"
                    class="flex min-w-0 flex-col justify-between gap-4 rounded-2xl border border-outline-variant bg-surface-container-lowest p-4 shadow-sm"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="text-base font-semibold text-on-surface">
                                Đề {{ formatExamNumber(resource.exam_number) }} · Lớp {{ activeGrade }}
                            </h3>
                            <span
                                class="material-symbols-outlined shrink-0 text-primary"
                                aria-hidden="true"
                            >
                                headphones
                            </span>
                        </div>

                        <p class="text-xs text-on-surface-variant">
                            Đề tự luyện PDF và phần nghe Listening kỳ 1
                        </p>

                        <div class="space-y-2">
                            <audio
                                v-if="resource.audio_url"
                                :ref="(el) => setAudioRef(resource.id, el)"
                                controls
                                preload="none"
                                class="w-full min-w-0"
                                :src="resource.audio_url"
                                :aria-label="`Nghe phần Listening đề số ${formatExamNumber(resource.exam_number)} lớp ${activeGrade}`"
                                @error="markAudioError(resource.id)"
                                @loadedmetadata="clearAudioError(resource.id)"
                            />
                            <p v-else class="text-xs text-on-surface-variant">
                                Chưa có file nghe cho đề này.
                            </p>

                            <div
                                v-if="audioErrors[resource.id]"
                                role="alert"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-outline-variant bg-surface-container-low p-3 text-xs text-on-surface"
                            >
                                <span>Không tải được file nghe. Vui lòng kiểm tra kết nối mạng và thử lại.</span>
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-lg border border-outline-variant bg-surface-container-lowest px-3 font-semibold text-primary hover:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    @click="retryAudio(resource.id)"
                                >
                                    Thử tải lại
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="resource.pdf_url" class="flex flex-wrap gap-2">
                        <UiButton
                            native
                            :href="resource.pdf_url"
                            target="_blank"
                            icon="picture_as_pdf"
                            variant="primary"
                            class="min-h-11 flex-1 justify-center"
                            :aria-label="`Mở đề PDF đề số ${formatExamNumber(resource.exam_number)} lớp ${activeGrade} trong tab mới`"
                        >
                            Mở đề PDF (tab mới)
                        </UiButton>
                        <UiButton
                            native
                            :href="buildDownloadUrl(resource.pdf_url)"
                            icon="download"
                            variant="secondary"
                            class="min-h-11 justify-center"
                            :aria-label="`Tải xuống đề PDF đề số ${formatExamNumber(resource.exam_number)} lớp ${activeGrade}`"
                        >
                            Tải PDF
                        </UiButton>
                    </div>
                </article>
            </section>
        </div>

        <PortalBottomNav active-tab="practice" />
    </div>
</template>
