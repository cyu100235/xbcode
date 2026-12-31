<template>
    <div v-if="visible" class="xb-ad-modal" :class="{ 'is-closing': closing }" role="presentation"
        @mousedown.self="requestClose">
        <div class="xb-ad-modal__frame" role="dialog" aria-modal="true" :aria-label="ad.title || '活动详情'">
            <!-- 头部装饰区：极光渐变、光环、星芒、点阵与波浪过渡 -->
            <header class="xb-ad-modal__hero">
                <div class="xb-ad-modal__hero-aurora" aria-hidden="true">
                    <span class="xb-ad-modal__orb xb-ad-modal__orb--one"></span>
                    <span class="xb-ad-modal__orb xb-ad-modal__orb--two"></span>
                    <span class="xb-ad-modal__orb xb-ad-modal__orb--three"></span>
                    <span class="xb-ad-modal__ring xb-ad-modal__ring--one"></span>
                    <span class="xb-ad-modal__ring xb-ad-modal__ring--two"></span>
                    <span class="xb-ad-modal__grid"></span>
                    <span class="xb-ad-modal__beam"></span>
                </div>
                <svg class="xb-ad-modal__spark xb-ad-modal__spark--one" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 1.8c.7 5.6 4.6 9.5 10.2 10.2-5.6.7-9.5 4.6-10.2 10.2C11.3 16.6 7.4 12.7 1.8 12 7.4 11.3 11.3 7.4 12 1.8Z"
                        fill="currentColor" />
                </svg>
                <svg class="xb-ad-modal__spark xb-ad-modal__spark--two" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 1.8c.7 5.6 4.6 9.5 10.2 10.2-5.6.7-9.5 4.6-10.2 10.2C11.3 16.6 7.4 12.7 1.8 12 7.4 11.3 11.3 7.4 12 1.8Z"
                        fill="currentColor" />
                </svg>
                <svg class="xb-ad-modal__spark xb-ad-modal__spark--three" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 1.8c.7 5.6 4.6 9.5 10.2 10.2-5.6.7-9.5 4.6-10.2 10.2C11.3 16.6 7.4 12.7 1.8 12 7.4 11.3 11.3 7.4 12 1.8Z"
                        fill="currentColor" />
                </svg>

                <button type="button" class="xb-ad-modal__close" aria-label="关闭弹窗" @click="requestClose">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true">
                        <path d="M6.4 6.4l11.2 11.2M17.6 6.4L6.4 17.6" fill="none" stroke="currentColor"
                            stroke-width="2.1" stroke-linecap="round" />
                    </svg>
                </button>

                <div class="xb-ad-modal__hero-inner">
                    <div class="xb-ad-modal__hero-copy">
                        <div class="xb-ad-modal__eyebrow">
                            <span class="xb-ad-modal__eyebrow-dot"></span>
                            <span>专属活动</span>
                        </div>
                        <h2 class="xb-ad-modal__title">{{ ad.title || '活动详情' }}</h2>
                        <div class="xb-ad-modal__title-line" aria-hidden="true">
                            <span></span>
                        </div>
                    </div>

                    <div class="xb-ad-modal__visual" v-if="ad.image">
                        <div class="xb-ad-modal__visual-frame">
                            <img :src="ad.image" alt="" />
                        </div>
                    </div>
                    <div class="xb-ad-modal__visual xb-ad-modal__visual--placeholder" v-else>
                        <div class="xb-ad-modal__emblem">
                            <svg viewBox="0 0 64 64" width="44" height="44" aria-hidden="true">
                                <path d="M32 6l6.4 16.2L55 28.6 38.4 35 32 51.2 25.6 35 9 28.6l16.6-6.4L32 6Z"
                                    fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" />
                                <circle cx="32" cy="28.6" r="4.2" fill="currentColor" />
                            </svg>
                        </div>
                    </div>
                </div>

                <svg class="xb-ad-modal__wave" viewBox="0 0 600 86" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 48c96 34 184 16 286 6 112-11 188-34 314-8v40H0V48Z" fill="#fbfcff" />
                    <path d="M0 48c96 34 184 16 286 6 112-11 188-34 314-8" fill="none"
                        stroke="rgba(255,255,255,0.55)" stroke-width="1.6" />
                </svg>
            </header>

            <!-- 内容区：固定高度内滚动 -->
            <div class="xb-ad-modal__content">
                <div class="xb-ad-modal__ornament" aria-hidden="true">
                    <span></span>
                    <i></i>
                    <span></span>
                </div>
                <p class="xb-ad-modal__desc" v-if="ad.desc">{{ ad.desc }}</p>
                <div class="xb-ad-modal__empty" v-else>暂无更多活动内容，敬请期待</div>
            </div>

            <!-- 底部操作区 -->
            <footer class="xb-ad-modal__footer">
                <button type="button" class="xb-ad-modal__button" @click="requestClose">
                    <span class="xb-ad-modal__button-shine" aria-hidden="true"></span>
                    <span class="xb-ad-modal__button-text">{{ ad.buttonText || '立即查看' }}</span>
                    <svg class="xb-ad-modal__button-arrow" viewBox="0 0 24 24" width="16" height="16"
                        aria-hidden="true">
                        <path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
            </footer>
        </div>
    </div>
</template>

<script>
export default {
    // 侧边栏广告数据由前端透传；弹窗的遮罩、边框与内容样式完全由本组件自行控制
    props: {
        sidebarAd: {
            type: Object,
            default: () => ({}),
        },
    },
    emits: ['close'],
    data() {
        return {
            visible: true,
            closing: false,
            previousOverflow: '',
            closeTimer: null,
        };
    },
    computed: {
        ad() {
            return this.sidebarAd || {};
        },
    },
    mounted() {
        this.previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', this.handleKeydown);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.handleKeydown);
        if (this.closeTimer) {
            clearTimeout(this.closeTimer);
            this.closeTimer = null;
        }
        document.body.style.overflow = this.previousOverflow || '';
    },
    methods: {
        handleKeydown(event) {
            if (event.key === 'Escape') {
                this.requestClose();
            }
        },
        requestClose() {
            if (this.closing) return;
            this.closing = true;
            // 等待收起动画结束后通知宿主卸载组件
            this.closeTimer = setTimeout(() => {
                this.closeTimer = null;
                this.visible = false;
                this.$emit('close');
            }, 180);
        },
    },
};
</script>

<style lang="scss" scoped>
.xb-ad-modal {
    position: fixed;
    inset: 0;
    z-index: 3000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(9, 14, 30, 0.58);
    backdrop-filter: blur(5px);
    animation: xb-ad-mask-in 0.22s ease-out both;

    &.is-closing {
        animation: xb-ad-mask-out 0.18s ease-in both;

        .xb-ad-modal__frame {
            animation: xb-ad-panel-out 0.18s ease-in both;
        }
    }

    /* 弹窗主体：宽度 60vw，高度 45vh，边框与圆角完全自定义 */
    &__frame {
        position: relative;
        width: 35vw;
        height: 45vh;
        max-width: calc(100vw - 32px);
        max-height: calc(100vh - 32px);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border-radius: 24px;
        border: 1px solid rgba(255, 255, 255, 0.65);
        background: #fbfcff;
        box-shadow:
            0 0 0 1px rgba(56, 104, 199, 0.08),
            0 32px 80px rgba(2, 8, 26, 0.42),
            0 8px 24px rgba(2, 8, 26, 0.18);
        animation: xb-ad-panel-in 0.26s cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    /* ---------------- 头部装饰 ---------------- */
    &__hero {
        position: relative;
        flex: 0 0 42%;
        min-height: 178px;
        overflow: hidden;
        background:
            radial-gradient(120% 150% at 12% 0%, #3b82f6 0%, rgba(59, 130, 246, 0) 58%),
            linear-gradient(135deg, #17358f 0%, #2558c7 42%, #2a9fd6 78%, #4fd1c5 100%);
    }

    &__hero-aurora {
        position: absolute;
        inset: 0;
        overflow: hidden;
    }

    &__orb {
        position: absolute;
        border-radius: 50%;
        filter: blur(2px);
        mix-blend-mode: screen;
        pointer-events: none;

        &--one {
            width: 210px;
            height: 210px;
            top: -92px;
            right: -64px;
            background: radial-gradient(circle at 35% 35%, rgba(255, 255, 255, 0.88) 0%,
                    rgba(125, 211, 252, 0.42) 34%, rgba(125, 211, 252, 0) 72%);
            animation: xb-ad-float 7s ease-in-out infinite;
        }

        &--two {
            width: 170px;
            height: 170px;
            bottom: -86px;
            left: -42px;
            background: radial-gradient(circle, rgba(103, 232, 249, 0.6) 0%, rgba(56, 189, 248, 0) 70%);
            animation: xb-ad-float 9s ease-in-out -2s infinite reverse;
        }

        &--three {
            width: 130px;
            height: 130px;
            top: 22%;
            left: 44%;
            background: radial-gradient(circle, rgba(196, 181, 253, 0.55) 0%, rgba(196, 181, 253, 0) 70%);
            animation: xb-ad-float 8s ease-in-out -4s infinite;
        }
    }

    &__ring {
        position: absolute;
        border-radius: 50%;
        pointer-events: none;

        &--one {
            width: 260px;
            height: 260px;
            top: -124px;
            right: -74px;
            border: 1px solid rgba(255, 255, 255, 0.26);
            box-shadow:
                inset 0 0 28px rgba(186, 230, 253, 0.2),
                0 0 24px rgba(125, 211, 252, 0.12);
        }

        &--two {
            width: 180px;
            height: 180px;
            top: -80px;
            right: -36px;
            border: 1px dashed rgba(255, 255, 255, 0.34);
        }
    }

    &__grid {
        position: absolute;
        inset: 0;
        background-image: radial-gradient(rgba(255, 255, 255, 0.5) 1.1px, transparent 1.1px);
        background-size: 15px 15px;
        opacity: 0.32;
        -webkit-mask-image: linear-gradient(112deg, rgba(0, 0, 0, 0.9) 0%, rgba(0, 0, 0, 0.35) 48%, transparent 78%);
        mask-image: linear-gradient(112deg, rgba(0, 0, 0, 0.9) 0%, rgba(0, 0, 0, 0.35) 48%, transparent 78%);
    }

    &__beam {
        position: absolute;
        width: 160px;
        height: 280px;
        top: -86px;
        right: 96px;
        transform: rotate(24deg);
        background: linear-gradient(180deg, rgba(255, 255, 255, 0.34) 0%, rgba(255, 255, 255, 0) 78%);
        filter: blur(6px);
    }

    &__spark {
        position: absolute;
        z-index: 2;
        color: rgba(255, 255, 255, 0.9);
        filter: drop-shadow(0 0 6px rgba(255, 255, 255, 0.65));
        pointer-events: none;
        animation: xb-ad-twinkle 3.6s ease-in-out infinite;

        &--one {
            width: 17px;
            height: 17px;
            top: 24px;
            left: 28px;
        }

        &--two {
            width: 11px;
            height: 11px;
            top: 58px;
            right: 64px;
            opacity: 0.78;
            animation-delay: -1.4s;
        }

        &--three {
            width: 13px;
            height: 13px;
            bottom: 48px;
            right: 34px;
            opacity: 0.62;
            animation-delay: -2.5s;
        }
    }

    &__close {
        position: absolute;
        top: 16px;
        right: 16px;
        z-index: 5;
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(255, 255, 255, 0.48);
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.16);
        color: rgba(255, 255, 255, 0.94);
        cursor: pointer;
        backdrop-filter: blur(8px);
        transition: all 0.2s ease;

        &:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }
    }

    &__hero-inner {
        position: relative;
        z-index: 3;
        height: 100%;
        padding: 30px 26px 38px;
        display: flex;
        align-items: center;
        gap: 18px;
    }

    &__hero-copy {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }

    &__eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 4px 11px 4px 9px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.38);
        background: rgba(255, 255, 255, 0.14);
        color: rgba(255, 255, 255, 0.94);
        font-size: 12px;
        letter-spacing: 0.14em;
        backdrop-filter: blur(6px);
    }

    &__eyebrow-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #a5f3fc;
        box-shadow: 0 0 8px #a5f3fc;
    }

    &__title {
        margin: 0;
        max-width: 100%;
        color: #ffffff;
        font-size: clamp(20px, 3.1vh, 28px);
        font-weight: 700;
        line-height: 1.32;
        letter-spacing: 0.02em;
        text-shadow: 0 4px 18px rgba(3, 22, 66, 0.36);
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
        word-break: break-word;
    }

    &__title-line {
        width: 44px;
        height: 3px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.3);
        overflow: hidden;

        span {
            display: block;
            width: 60%;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #ffffff 0%, #a5f3fc 100%);
            box-shadow: 0 0 10px rgba(165, 243, 252, 0.8);
        }
    }

    &__visual {
        flex: 0 0 auto;
        width: 37%;
        max-width: 132px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    &__visual-frame {
        width: 100%;
        aspect-ratio: 4 / 3;
        padding: 4px;
        border-radius: 16px;
        background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), rgba(186, 230, 253, 0.55));
        box-shadow:
            0 14px 28px rgba(3, 18, 54, 0.32),
            inset 0 1px 0 rgba(255, 255, 255, 0.9);
        transform: rotate(3deg);

        img {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: cover;
            border-radius: 12px;
        }
    }

    &__emblem {
        width: 86px;
        height: 86px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 26px;
        color: rgba(255, 255, 255, 0.94);
        border: 1px solid rgba(255, 255, 255, 0.4);
        background:
            linear-gradient(145deg, rgba(255, 255, 255, 0.28), rgba(255, 255, 255, 0.06));
        box-shadow:
            0 16px 30px rgba(3, 18, 54, 0.24),
            inset 0 1px 0 rgba(255, 255, 255, 0.46);
        backdrop-filter: blur(8px);
        transform: rotate(4deg);
    }

    &__wave {
        position: absolute;
        left: 0;
        right: 0;
        bottom: -1px;
        z-index: 2;
        width: 100%;
        height: 42px;
        display: block;
        pointer-events: none;
    }

    /* ---------------- 内容区 ---------------- */
    &__content {
        position: relative;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        padding: 18px 28px 16px;
        background:
            radial-gradient(90% 70% at 100% 0%, rgba(191, 219, 254, 0.22) 0%, rgba(191, 219, 254, 0) 62%),
            #fbfcff;

        &::-webkit-scrollbar {
            width: 6px;
        }

        &::-webkit-scrollbar-thumb {
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.38);
        }
    }

    &__ornament {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 12px;

        span {
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, rgba(148, 163, 184, 0), rgba(148, 163, 184, 0.42),
                    rgba(148, 163, 184, 0));
        }

        i {
            width: 7px;
            height: 7px;
            border-radius: 2px;
            background: linear-gradient(135deg, #598bfd 0%, #35b3c9 100%);
            transform: rotate(45deg);
            box-shadow: 0 0 8px rgba(89, 139, 253, 0.38);
        }
    }

    &__desc {
        margin: 0;
        font-size: 14px;
        line-height: 1.9;
        color: #475569;
        white-space: pre-wrap;
        word-break: break-word;
        letter-spacing: 0.01em;
    }

    &__empty {
        padding: 28px 0;
        text-align: center;
        font-size: 14px;
        color: #94a3b8;
    }

    /* ---------------- 底部操作区 ---------------- */
    &__footer {
        position: relative;
        flex: 0 0 auto;
        padding: 14px 26px 20px;
        background: #fbfcff;

        &::before {
            content: '';
            position: absolute;
            top: 0;
            left: 26px;
            right: 26px;
            height: 1px;
            background: linear-gradient(90deg, rgba(148, 163, 184, 0), rgba(148, 163, 184, 0.34),
                    rgba(148, 163, 184, 0));
        }
    }

    &__button {
        position: relative;
        width: 100%;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: none;
        border-radius: 12px;
        overflow: hidden;
        background: linear-gradient(120deg, #2f6bf3 0%, #598bfd 48%, #2fb6c9 100%);
        color: #ffffff;
        font-size: 14px;
        font-weight: 600;
        letter-spacing: 0.05em;
        cursor: pointer;
        box-shadow:
            0 10px 24px rgba(47, 107, 243, 0.3),
            inset 0 1px 0 rgba(255, 255, 255, 0.28);
        transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;

        &:hover {
            transform: translateY(-1px);
            filter: brightness(1.05);
            box-shadow:
                0 14px 28px rgba(47, 107, 243, 0.36),
                inset 0 1px 0 rgba(255, 255, 255, 0.32);

            .xb-ad-modal__button-shine {
                transform: translateX(160%) skewX(-24deg);
            }

            .xb-ad-modal__button-arrow {
                transform: translateX(3px);
            }
        }

        &:active {
            transform: translateY(0);
        }
    }

    &__button-shine {
        position: absolute;
        top: 0;
        left: -60%;
        width: 40%;
        height: 100%;
        background: linear-gradient(90deg, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0.38),
                rgba(255, 255, 255, 0));
        transform: translateX(0) skewX(-24deg);
        transition: transform 0.55s ease;
        pointer-events: none;
    }

    &__button-text {
        position: relative;
        z-index: 1;
    }

    &__button-arrow {
        position: relative;
        z-index: 1;
        transition: transform 0.18s ease;
    }
}

@keyframes xb-ad-mask-in {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes xb-ad-mask-out {
    from { opacity: 1; }
    to { opacity: 0; }
}

@keyframes xb-ad-panel-in {
    from {
        opacity: 0;
        transform: translateY(18px) scale(0.95);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes xb-ad-panel-out {
    from {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
    to {
        opacity: 0;
        transform: translateY(12px) scale(0.97);
    }
}

@keyframes xb-ad-float {
    0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
    50% { transform: translate3d(0, 10px, 0) scale(1.06); }
}

@keyframes xb-ad-twinkle {
    0%, 100% { opacity: 0.86; transform: scale(1) rotate(0deg); }
    50% { opacity: 0.45; transform: scale(0.78) rotate(18deg); }
}

@media (max-width: 480px) {
    .xb-ad-modal {
        padding: 14px;

        &__frame {
            width: calc(100vw - 28px);
            height: 52vh;
            border-radius: 20px;
        }

        &__hero {
            flex-basis: 40%;
            min-height: 164px;
        }

        &__hero-inner {
            padding: 26px 20px 32px;
            gap: 12px;
        }

        &__visual {
            width: 34%;
            max-width: 108px;
        }

        &__content {
            padding: 16px 20px 14px;
        }

        &__footer {
            padding: 12px 20px 16px;
        }
    }
}

@media (prefers-reduced-motion: reduce) {
    .xb-ad-modal,
    .xb-ad-modal__frame,
    .xb-ad-modal__orb,
    .xb-ad-modal__spark {
        animation: none !important;
    }
}
</style>
