<template>
    <div class="plugin-container">
        <div class="body-container">
            <div class="progress">
                <div :class="item.type" v-for="(item, index) in progress.list" :key="index">
                    - {{ item.text }}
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
            progress: {
                step: '',
                plugin: null,
                list: [],
            },
        }
    },
    mounted() {
        this.progress.plugin = this.plugin;
        this.addStep(`${this.t('正在预检')} 【${this.plugin.title}】 ${this.t('插件')}...`, 'preChecked')
        setTimeout(() => {
            // 取第一个数组
            const step = this.steps[0]?.name ?? null;
            this.progress.step = step;
            this.install();
        }, 500);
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
            this.$xbcode.$http.post('app/xbCode/admin/Plugins/install', {
                step: this.progress.step,
                name: this.progress.plugin.name,
                version: this.progress.plugin.version,
            }).then(res => {
                if (step.next === 'success') {
                    this.addStep(res?.data?.text ?? this.t('插件安装完成...'), 'success', 'success');
                    this.$xbcode.useConfirm(this.t('插件安装完成...'), 'success', this.t('温馨提示'), {
                        showCancelButton: false,
                    }).then(() => {
                        this.$emit('refresh');
                        this.$emit('close')
                    })
                } else if (step.next && res?.data?.text) {
                    this.addStep(res?.data?.text ?? this.t('插件安装中...'), step.next)
                    this.progress.step = step.next
                    this.install()
                } else {
                    this.addStep(res?.msg ?? this.t('插件安装失败'), 'fail', 'error')
                }
            }).catch(err => {
                this.addStep(err?.response?.data?.msg ?? err?.message, 'fail', 'error')
            })
        },
        addStep(text, step, type = 'text') {
            this.progress.step = step
            this.progress.list.push({
                text,
                type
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
            color: #fff;
            padding: 20px;
            font-size: 14px;
            line-height: 25px;
            background-color: #0f1624;

            .text {
                color: #fff;
            }

            .success {
                color: #50bc1a;
            }

            .error {
                color: #f56c6c;
            }
        }
    }
}
</style>