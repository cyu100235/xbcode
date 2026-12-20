<template>
    <div class="install-container">
        <div class="plugin-head" v-if="item">
            <div class="title-row">
                <span class="title">正在准备安装「{{ item.title }}」</span>
                <el-tag size="small" :type="item.type === 'app' ? 'success' : 'primary'" effect="plain">
                    {{ item.type === 'app' ? '应用插件' : '通用插件' }}
                </el-tag>
            </div>
            <div class="meta">标识：{{ item.name }} · 版本：{{ item.version }} · 作者：{{ item.author || '未知' }}</div>
            <div class="deps-tip" v-if="item.type === 'app' && dependencies.length">
                安装时将自动安装已购买的依赖通用插件：{{ dependencies.map((dep) => dep.title).join('、') }}
            </div>
        </div>
        <div class="progress-panel">
            <div class="progress-item" :class="line.type" v-for="(line, index) in progress.list" :key="index">
                <span class="dot"></span>
                <span class="text">{{ line.text }}</span>
            </div>
            <div class="progress-item running" v-if="progress.running">
                <span class="dot"></span>
                <span class="text">正在处理中...</span>
            </div>
        </div>
        <div class="footer" v-if="progress.failed">
            <el-button type="primary" plain @click="retry">重新开始</el-button>
            <el-button type="primary" @click="close">关闭</el-button>
        </div>
    </div>
</template>

<script>
export default {
    props: {
        plugin: {
            type: Object,
            default: null,
        },
        onPrepared: {
            type: Function,
            default: null,
        },
    },
    data() {
        return {
            item: null,
            dependencies: [],
            unmounted: false,
            progress: {
                step: '',
                running: false,
                done: false,
                failed: false,
                list: [],
            },
        }
    },
    mounted() {
        if (this.plugin && this.plugin.name) {
            this.item = { ...this.plugin };
            this.dependencies = (this.item.dependencies || []).map((dep) => ({ ...dep }));
            this.start();
        } else {
            this.loadItem();
        }
    },
    beforeUnmount() {
        this.unmounted = true;
    },
    methods: {
        loadItem() {
            this.$xbcode.useGet('app/xbPlugins/admin/Plugins/index').then((res) => {
                const list = res?.data?.items ?? [];
                const found = list.find((item) => item.name === (this.plugin?.name || this.name));
                if (found) {
                    this.item = { ...found };
                    this.dependencies = (found.dependencies || []).map((dep) => ({ ...dep }));
                    this.start();
                } else {
                    this.$xbcode.useNotify('未找到插件信息', 'error');
                }
            }).catch((err) => {
                this.$xbcode.useNotify(this.errMsg(err), 'error');
            });
        },
        start() {
            if (!this.item) {
                return;
            }
            this.progress.list = [];
            this.progress.done = false;
            this.progress.failed = false;
            this.addLine(`开始准备安装「${this.item.title}」（v${this.item.version}）...`, 'info');
            this.runStep('preChecked');
        },
        runStep(step) {
            if (this.unmounted || !this.item) {
                return;
            }
            this.progress.running = true;
            this.progress.step = step;
            this.$xbcode.usePost('app/xbPlugins/admin/Plugins/install', {
                step: step,
                name: this.item.name,
                version: this.item.version,
            }).then((res) => {
                if (this.unmounted) {
                    return;
                }
                const data = res?.data ?? {};
                if (data.text) {
                    this.addLine(data.text, 'success');
                }
                const next = data.next || '';
                if (next === 'prepared' || next === 'success') {
                    this.prepareDone();
                } else if (next) {
                    setTimeout(() => {
                        this.runStep(next);
                    }, 300);
                } else {
                    this.progress.running = false;
                    this.progress.failed = true;
                }
            }).catch((err) => {
                if (this.unmounted) {
                    return;
                }
                this.progress.running = false;
                this.progress.failed = true;
                this.addLine(this.errMsg(err), 'error');
            });
        },
        prepareDone() {
            this.progress.running = false;
            this.progress.done = true;
            this.addLine('安装包准备完成，即将进入安装流程...', 'success');
            const onPrepared = typeof this.onPrepared === 'function' ? this.onPrepared : null;
            const item = this.item;
            setTimeout(() => {
                this.$emit('close');
                setTimeout(() => {
                    if (onPrepared) {
                        onPrepared(item);
                    }
                }, 200);
            }, 400);
        },
        addLine(text, type = 'info') {
            this.progress.list.push({
                text: text,
                type: type,
            });
        },
        retry() {
            this.start();
        },
        close() {
            this.$emit('close');
        },
        errMsg(err) {
            return err?.response?.data?.msg ?? err?.msg ?? err?.message ?? '安装失败';
        },
    },
}
</script>

<style lang="scss" scoped>
.install-container {
    height: 100%;
    padding: 20px;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: 14px;

    .plugin-head {
        .title-row {
            display: flex;
            align-items: center;
            gap: 8px;

            .title {
                font-size: 17px;
                font-weight: 600;
                color: #303133;
            }
        }

        .meta {
            margin-top: 6px;
            font-size: 12px;
            color: #909399;
        }

        .deps-tip {
            margin-top: 8px;
            padding: 8px 10px;
            font-size: 12px;
            line-height: 1.6;
            color: #409eff;
            background-color: #ecf5ff;
            border-radius: 4px;
        }
    }

    .progress-panel {
        flex: 1;
        overflow-y: auto;
        padding: 14px 16px;
        border-radius: 6px;
        background-color: #101828;
        color: #f1f5f9;
        font-size: 13px;
        line-height: 1.9;

        .progress-item {
            display: flex;
            align-items: flex-start;
            gap: 8px;

            .dot {
                width: 7px;
                height: 7px;
                margin-top: 8px;
                border-radius: 50%;
                background-color: #64748b;
                flex-shrink: 0;
            }

            .text {
                word-break: break-all;
            }

            &.info {
                color: #cbd5e1;
            }

            &.success {
                color: #4ade80;

                .dot {
                    background-color: #4ade80;
                }
            }

            &.error {
                color: #f87171;

                .dot {
                    background-color: #f87171;
                }
            }

            &.running {
                color: #93c5fd;

                .dot {
                    background-color: #60a5fa;
                    animation: pulse 1s infinite ease-in-out;
                }
            }
        }
    }

    .footer {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }
}

@keyframes pulse {
    0%, 100% {
        opacity: 0.35;
    }

    50% {
        opacity: 1;
    }
}
</style>
