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
        if (!this.plugin) {
            return;
        }
        this.addStep(`正在预检 【${this.plugin.title}】 插件...`, 'preChecked');
        setTimeout(() => {
            const step = this.steps?.[0]?.name ?? null;
            this.progress.step = step;
            this.update();
        }, 500);
    },
    methods: {
        update() {
            const step = (this.steps || []).find((item) => item.name === this.progress.step);
            if (!step) {
                this.addStep('未知步骤', 'fail', 'error');
                return;
            }
            this.$xbcode.$http.post('app/xbPlugins/admin/Plugins/update', {
                step: this.progress.step,
                name: this.progress.plugin.name,
                version: this.progress.plugin.version,
            }).then((res) => {
                if (step.next === 'success') {
                    this.addStep(res?.data?.text ?? '插件更新完成...', 'success', 'success');
                    this.$xbcode.useConfirm('插件更新完成...', 'success', '温馨提示', {
                        showCancelButton: false,
                    }).then(() => {
                        this.$emit('refresh');
                        this.$emit('close');
                    });
                } else if (step.next && res?.data?.text) {
                    this.addStep(res?.data?.text ?? '插件更新中...', step.next);
                    this.progress.step = step.next;
                    this.update();
                } else {
                    this.addStep(res?.msg ?? '插件更新失败', 'fail', 'error');
                }
            }).catch((err) => {
                this.addStep(err?.response?.data?.msg ?? err?.msg ?? err?.message, 'fail', 'error');
            });
        },
        addStep(text, step, type = 'text') {
            this.progress.step = step;
            this.progress.list.push({
                text,
                type,
            });
        },
    },
}
</script>

<style lang="scss" scoped>
.plugin-container {
    height: 100%;

    .body-container {
        height: 100%;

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
