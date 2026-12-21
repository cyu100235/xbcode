<template>
    <div class="plugin-container">
        <div class="body-container">
            <div class="progress" ref="progressBox">
                <div :class="item.type" v-for="(item, index) in progress.list" :key="index">
                    - {{ item.text }}
                </div>
                <div class="loading" v-if="loading">
                    <span class="spinner"></span>
                    <span class="loading-text">{{ t('正在卸载插件中') }}<span class="dot" v-for="n in 3" :key="n">.</span></span>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    props: {
        plugin: Object,
        steps: Array,
    },
    data() {
        return {
            finished: false,
            loading: false,
            progressKey: '',
            progress: {
                step: '',
                plugin: null,
                list: [],
                pollIndex: 0,
                polling: false,
                pollTimer: null,
                pollSession: 0,
                logQueue: [],
                revealTimer: null,
                drainResolvers: [],
            },
        }
    },
    mounted() {
        this.progressKey = `uninstall-${Date.now()}-${Math.random().toString(36).slice(2)}`
        this.progress.plugin = this.plugin;
        this.addStep(`${this.t('正在卸载')} 【${this.plugin.title}】 ${this.t('插件')}...`, 'install')
        setTimeout(() => {
            // 取第一个数组
            const step = this.steps[0]?.name ?? null;
            this.progress.step = step;
            this.install();
        }, 500);
    },
    beforeUnmount() {
        this.handleComponentClose()
    },
    beforeDestroy() {
        this.handleComponentClose()
    },
    computed: {
        // 当前语言标识：读取一次让下方 computed 依赖语言状态，切换语言后自动重算
        locale() {
            return this.$xbcode?.language?.locale ?? 'zh_CN'
        },
        // 翻译文案：读取 locale 建立响应式依赖，切换语言后 computed 自动重算
        t() {
            const translate = this.$xbcode?.t
            this.locale
            return (text) => (translate ? translate(text) : text)
        },
    },
    methods: {
        install() {
            const step = this.steps.find(item => item.name === this.progress.step);
            if (!step) {
                this.addStep(this.t('未知步骤'), 'fail', 'error');
                return;
            }
            const isUninstallStep = step.name === 'uninstall'
            if (isUninstallStep) {
                this.startProgressPolling()
            }
            // 收尾步骤耗时很短，不显示 loading，避免完成瞬间闪烁
            if (step.name !== 'finish') {
                this.loading = true
                this.scrollToBottom()
            }
            this.$xbcode.$http.post('app/xbCode/admin/Plugins/uninstall', {
                step: this.progress.step,
                name: this.progress.plugin.name,
                version: this.progress.plugin.version,
                progress_key: this.progressKey,
            }).then(async res => {
                if (isUninstallStep) {
                    this.stopProgressPolling()
                    await this.flushProgressLogs()
                    await this.waitLogQueueDrained()
                }
                this.loading = false
                if (step.next === 'success') {
                    this.addStep(res?.data?.text ?? this.t('插件卸载完成...'), 'success', 'success');
                    this.finished = true;
                } else if (step.next && res?.data?.text) {
                    this.addStep(res?.data?.text ?? this.t('插件卸载中...'), step.next)
                    this.progress.step = step.next
                    this.install()
                } else {
                    this.addStep(res?.msg ?? this.t('插件卸载失败'), 'fail', 'error')
                }
            }).catch(async err => {
                if (isUninstallStep) {
                    this.stopProgressPolling()
                    await this.flushProgressLogs()
                    await this.waitLogQueueDrained()
                }
                this.loading = false
                this.addStep(err?.response?.data?.msg ?? err?.message, 'fail', 'error')
            })
        },
        handleComponentClose() {
            this.stopProgressPolling()
            this.clearLogRevealTimer()
            if (this.finished) {
                this.finished = false
                this.$emit('refresh')
            }
        },
        startProgressPolling() {
            this.stopProgressPolling()
            this.progress.pollSession += 1
            const token = this.progress.pollSession
            this.progress.pollIndex = 0
            this.progress.logQueue = []
            this.progress.drainResolvers = []
            this.progress.polling = true
            this.pollProgress(token)
        },
        stopProgressPolling() {
            this.progress.polling = false
            if (this.progress.pollTimer) {
                clearTimeout(this.progress.pollTimer)
                this.progress.pollTimer = null
            }
            this.progress.pollSession += 1
        },
        pollProgress(token) {
            if (!this.progress.polling || token !== this.progress.pollSession) {
                return
            }
            this.progress.pollTimer = null
            this.fetchProgressLogs().then(logs => {
                if (token === this.progress.pollSession) {
                    this.appendProgressLogs(logs)
                }
                if (this.progress.polling && token === this.progress.pollSession) {
                    this.progress.pollTimer = setTimeout(() => this.pollProgress(token), 150)
                }
            }).catch(() => {
                if (this.progress.polling && token === this.progress.pollSession) {
                    this.progress.pollTimer = setTimeout(() => this.pollProgress(token), 1000)
                }
            })
        },
        fetchProgressLogs() {
            const name = this.progress.plugin?.name
            if (!name) {
                return Promise.resolve([])
            }
            return this.$xbcode.$http.post('app/xbCode/admin/Plugins/uninstall', {
                step: 'progress',
                name,
                version: this.progress.plugin?.version ?? '',
                progress_key: this.progressKey,
            }).then(res => res?.data?.logs ?? [])
        },
        flushProgressLogs() {
            return this.fetchProgressLogs().then(logs => {
                this.appendProgressLogs(logs)
            }).catch(() => {})
        },
        appendProgressLogs(logs) {
            if (!Array.isArray(logs) || logs.length <= this.progress.pollIndex) {
                return
            }
            // 已有 Composer 日志开始输出时隐藏 loading，后续日志逐行展示
            this.loading = false
            for (let i = this.progress.pollIndex; i < logs.length; i++) {
                const item = logs[i]
                const text = typeof item === 'string' ? item : (item?.text ?? '')
                if (!text) {
                    continue
                }
                let type = 'text'
                if (typeof item !== 'string') {
                    if (item?.type === 'error') type = 'error'
                    else if (item?.type === 'warning') type = 'warning'
                }
                this.progress.logQueue.push({ text, type })
            }
            this.progress.pollIndex = logs.length
            this.drainLogQueue()
        },
        drainLogQueue() {
            if (this.progress.revealTimer) {
                return
            }
            if (!this.progress.logQueue.length) {
                const resolvers = this.progress.drainResolvers.splice(0)
                resolvers.forEach(resolve => resolve())
                return
            }
            const item = this.progress.logQueue.shift()
            this.progress.list.push(item)
            this.scrollToBottom()
            this.progress.revealTimer = setTimeout(() => {
                this.progress.revealTimer = null
                this.drainLogQueue()
            }, 200)
        },
        waitLogQueueDrained() {
            if (!this.progress.logQueue.length && !this.progress.revealTimer) {
                return Promise.resolve()
            }
            return new Promise(resolve => {
                this.progress.drainResolvers.push(resolve)
            })
        },
        clearLogRevealTimer() {
            if (this.progress.revealTimer) {
                clearTimeout(this.progress.revealTimer)
                this.progress.revealTimer = null
            }
        },
        addStep(text, step, type = 'text') {
            this.progress.step = step
            this.progress.list.push({
                text,
                type
            })
            this.scrollToBottom()
        },
        scrollToBottom() {
            this.$nextTick(() => {
                const el = this.$refs.progressBox
                if (el) {
                    el.scrollTop = el.scrollHeight
                }
            })
        }
    },
}
</script>

<style lang="scss" scoped>
.plugin-container {
    height: 100%;

    .body-container {
        height: 100%;

        .xb-upload {
            padding: 20px;
        }

        .progress {
            height: 100%;
            max-height: 100%;
            overflow-y: auto;
            overflow-x: hidden;
            box-sizing: border-box;
            color: #fff;
            padding: 20px;
            font-size: 14px;
            line-height: 25px;
            background-color: #0f1624;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.35) transparent;

            &::-webkit-scrollbar {
                width: 6px;
            }

            &::-webkit-scrollbar-thumb {
                background: rgba(255, 255, 255, 0.35);
                border-radius: 3px;
            }

            &::-webkit-scrollbar-track {
                background: transparent;
            }

            .text {
                color: #fff;
                white-space: pre-wrap;
                word-break: break-all;
            }

            .warning {
                color: #e6a23c;
                white-space: pre-wrap;
                word-break: break-all;
            }

            .success {
                color: #50bc1a;
                white-space: pre-wrap;
                word-break: break-all;
            }

            .error {
                color: #f56c6c;
                white-space: pre-wrap;
                word-break: break-all;
            }

            .loading {
                display: flex;
                align-items: center;
                gap: 8px;
                color: #e6a23c;

                .spinner {
                    width: 12px;
                    height: 12px;
                    flex-shrink: 0;
                    border: 2px solid rgba(255, 255, 255, 0.25);
                    border-top-color: #409eff;
                    border-radius: 50%;
                    animation: xb-progress-spin 0.8s linear infinite;
                }

                .loading-text {
                    display: inline-flex;
                    align-items: center;
                }

                .dot {
                    opacity: 0;
                    animation: xb-dot-blink 1.2s infinite;

                    &:nth-of-type(1) {
                        animation-delay: 0s;
                    }

                    &:nth-of-type(2) {
                        animation-delay: 0.2s;
                    }

                    &:nth-of-type(3) {
                        animation-delay: 0.4s;
                    }
                }
            }
        }
    }
}

@keyframes xb-progress-spin {
    to {
        transform: rotate(360deg);
    }
}

@keyframes xb-dot-blink {
    0%,
    20% {
        opacity: 0;
    }
    40%,
    80% {
        opacity: 1;
    }
    100% {
        opacity: 0;
    }
}
</style>