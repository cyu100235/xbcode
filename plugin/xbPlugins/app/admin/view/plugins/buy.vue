<template>
    <div class="buy-container">
        <template v-if="item">
            <div class="plugin-head">
                <div class="title-row">
                    <span class="title">{{ item.title }}</span>
                    <el-tag size="small" :type="item.type === 'app' ? 'success' : 'primary'" effect="plain">
                        {{ item.type === 'app' ? '应用插件' : '通用插件' }}
                    </el-tag>
                </div>
                <div class="meta">标识：{{ item.name }} · 版本：{{ item.version }} · 作者：{{ item.author || '未知' }}</div>
                <div class="desc">{{ item.desc || '暂无描述' }}</div>
            </div>
            <div class="price-box">
                <span class="label">购买价格</span>
                <span v-if="item.is_free" class="free">免费</span>
                <span v-else class="price">￥{{ formatPrice(item.price) }}</span>
                <el-tag v-if="item.purchased && !item.is_free" type="success" size="small">已购买</el-tag>
            </div>
            <div class="deps" v-if="item.type === 'app' && dependencies.length">
                <div class="deps-title">应用插件依赖的通用插件（需先购买后才可安装应用）</div>
                <div class="dep-item" v-for="dep in dependencies" :key="dep.name">
                    <div class="dep-info">
                        <span class="dep-name">{{ dep.title }}</span>
                        <span class="dep-sub">{{ dep.name }} · {{ dep.is_free ? '免费' : '￥' + formatPrice(dep.price) }}</span>
                    </div>
                    <div class="dep-action">
                        <el-tag v-if="dep.purchased || dep.is_free" type="success" size="small">已购买</el-tag>
                        <el-button v-else type="warning" size="small" :loading="buyingDep === dep.name"
                            @click="buyDependency(dep)">购买</el-button>
                    </div>
                </div>
            </div>
            <div class="pay-tip" v-if="payTip">{{ payTip }}</div>
            <div class="footer">
                <el-button @click="close">关闭</el-button>
                <el-button v-if="!item.purchased && !item.is_free" type="primary" :loading="paying"
                    @click="confirmBuy">确认购买（￥{{ formatPrice(item.price) }}）</el-button>
                <el-tag v-if="item.is_free" type="success" size="large">免费插件无需购买</el-tag>
                <el-tag v-if="item.purchased && !item.is_free" type="success" size="large">已完成购买</el-tag>
            </div>
        </template>
        <div class="loading" v-else v-loading="true"></div>
    </div>
</template>

<script>
export default {
    props: {
        plugin: {
            type: Object,
            default: null,
        },
        name: {
            type: String,
            default: '',
        },
        onRefresh: {
            type: Function,
            default: null,
        },
    },
    data() {
        return {
            item: null,
            dependencies: [],
            paying: false,
            buyingDep: '',
            payTip: '',
        }
    },
    mounted() {
        if (this.plugin && this.plugin.name) {
            this.item = { ...this.plugin };
            this.dependencies = (this.item.dependencies || []).map((dep) => ({ ...dep }));
        } else {
            this.loadItem();
        }
    },
    methods: {
        loadItem() {
            const pluginName = this.plugin?.name || this.name;
            this.$xbcode.useGet('app/xbPlugins/admin/Plugins/index').then((res) => {
                const list = res?.data?.items ?? [];
                const found = list.find((item) => item.name === pluginName);
                if (found) {
                    this.item = { ...found };
                    this.dependencies = (found.dependencies || []).map((dep) => ({ ...dep }));
                } else {
                    this.$xbcode.useNotify('未找到插件信息', 'error');
                }
            }).catch((err) => {
                this.$xbcode.useNotify(this.errMsg(err), 'error');
            });
        },
        confirmBuy() {
            if (!this.item) {
                return;
            }
            this.$xbcode.useConfirm(`是否确认购买插件「${this.item.title}」？`, 'warning').then(() => {
                this.paying = true;
                this.payTip = '';
                this.$xbcode.usePost('app/xbPlugins/admin/Plugins/buy', {
                    name: this.item.name,
                }).then((res) => {
                    const data = res?.data ?? {};
                    if (data.paid) {
                        this.item.purchased = true;
                        this.$xbcode.useNotify(data.msg || '购买成功', 'success');
                        this.refreshParent();
                        this.$emit('refresh');
                        this.close();
                    } else {
                        this.payTip = data.msg || '订单已创建，请完成支付';
                        if (data.pay_url) {
                            window.open(data.pay_url, '_blank');
                        }
                        this.refreshParent();
                    }
                }).catch((err) => {
                    this.$xbcode.useNotify(this.errMsg(err), 'error');
                }).finally(() => {
                    this.paying = false;
                });
            }).catch(() => {});
        },
        buyDependency(dep) {
            this.$xbcode.useConfirm(`是否确认购买通用插件「${dep.title}」？`, 'warning').then(() => {
                this.buyingDep = dep.name;
                this.$xbcode.usePost('app/xbPlugins/admin/Plugins/buy', {
                    name: dep.name,
                }).then((res) => {
                    const data = res?.data ?? {};
                    if (data.paid) {
                        dep.purchased = true;
                        this.$xbcode.useNotify(data.msg || '购买成功', 'success');
                        this.refreshParent();
                        this.$emit('refresh');
                    } else {
                        this.$xbcode.useNotify(data.msg || '订单已创建，请完成支付', 'warning');
                        if (data.pay_url) {
                            window.open(data.pay_url, '_blank');
                        }
                    }
                }).catch((err) => {
                    this.$xbcode.useNotify(this.errMsg(err), 'error');
                }).finally(() => {
                    this.buyingDep = '';
                });
            }).catch(() => {});
        },
        refreshParent() {
            if (typeof this.onRefresh === 'function') {
                this.onRefresh();
            }
        },
        close() {
            this.$emit('close');
        },
        formatPrice(value) {
            return Number(value || 0).toFixed(2);
        },
        errMsg(err) {
            return err?.response?.data?.msg ?? err?.msg ?? err?.message ?? '操作失败';
        },
    },
}
</script>

<style lang="scss" scoped>
.buy-container {
    height: 100%;
    padding: 20px;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: 14px;
    overflow-y: auto;

    .plugin-head {
        .title-row {
            display: flex;
            align-items: center;
            gap: 8px;

            .title {
                font-size: 18px;
                font-weight: 600;
                color: #303133;
            }
        }

        .meta {
            margin-top: 6px;
            font-size: 12px;
            color: #909399;
        }

        .desc {
            margin-top: 10px;
            font-size: 13px;
            line-height: 1.7;
            color: #606266;
        }
    }

    .price-box {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        border-radius: 6px;
        background-color: #f7f8fa;

        .label {
            font-size: 13px;
            color: #606266;
        }

        .price {
            font-size: 20px;
            font-weight: 600;
            color: var(--el-color-danger);
        }

        .free {
            font-size: 18px;
            font-weight: 600;
            color: var(--el-color-success);
        }
    }

    .deps {
        border: 1px solid #ebeef5;
        border-radius: 6px;
        padding: 12px 14px;

        .deps-title {
            font-size: 13px;
            font-weight: 500;
            color: #303133;
            margin-bottom: 8px;
        }

        .dep-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 0;
            border-top: 1px solid #f2f3f5;

            &:first-of-type {
                border-top: none;
            }

            .dep-info {
                display: flex;
                flex-direction: column;
                gap: 2px;

                .dep-name {
                    font-size: 14px;
                    color: #303133;
                }

                .dep-sub {
                    font-size: 12px;
                    color: #909399;
                }
            }
        }
    }

    .pay-tip {
        padding: 8px 12px;
        font-size: 13px;
        color: #e6a23c;
        background-color: #fdf6ec;
        border-radius: 4px;
    }

    .footer {
        margin-top: auto;
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 10px;
    }

    .loading {
        flex: 1;
        min-height: 200px;
    }
}
</style>
