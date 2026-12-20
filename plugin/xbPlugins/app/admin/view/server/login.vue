<template>
    <div class="login-container">
        <div class="qrcode-box">
            <img v-if="qrcode" :src="qrcode" class="qrcode-image" alt="登录二维码" />
            <div v-else class="qrcode-loading" v-loading="true"></div>
            <div v-if="expired" class="qrcode-mask" @click="getQrcode">
                <span>二维码已过期</span>
                <span>点击重新获取</span>
            </div>
        </div>
        <div class="tips">
            <p class="main-tip">请使用积木云云端账号扫码登录</p>
            <p class="mock-tip" v-if="mock">当前为模拟数据模式，二维码将自动确认登录</p>
            <p class="sub-tip" v-else>登录后即可购买、下载、安装与更新插件</p>
        </div>
        <div class="actions">
            <el-button text type="primary" @click="getQrcode">刷新二维码</el-button>
        </div>
    </div>
</template>

<script>
export default {
    props: {
        onLogin: {
            type: Function,
            default: null,
        },
        onRefresh: {
            type: Function,
            default: null,
        },
    },
    data() {
        return {
            code: '',
            qrcode: '',
            mock: false,
            expired: false,
            timer: null,
            unmounted: false,
        }
    },
    mounted() {
        this.getQrcode();
    },
    beforeUnmount() {
        this.unmounted = true;
        this.clearTimer();
    },
    methods: {
        clearTimer() {
            if (this.timer) {
                clearTimeout(this.timer);
                this.timer = null;
            }
        },
        getQrcode() {
            this.clearTimer();
            this.expired = false;
            this.qrcode = '';
            this.code = '';
            this.$xbcode.useGet('app/xbPlugins/admin/Server/qrcode').then((res) => {
                if (this.unmounted) {
                    return;
                }
                const data = res?.data ?? {};
                this.code = data.code || '';
                this.qrcode = data.url || '';
                this.mock = !!data.mock;
                if (!this.code || !this.qrcode) {
                    this.$xbcode.useNotify('获取登录二维码失败', 'error');
                    this.expired = true;
                    return;
                }
                this.poll();
            }).catch((err) => {
                if (this.unmounted) {
                    return;
                }
                this.expired = true;
                this.$xbcode.useNotify(this.errMsg(err), 'error');
            });
        },
        poll() {
            this.clearTimer();
            if (!this.code || this.unmounted) {
                return;
            }
            this.timer = setTimeout(() => {
                this.check();
            }, 2000);
        },
        check() {
            if (!this.code || this.unmounted) {
                return;
            }
            this.$xbcode.useGet('app/xbPlugins/admin/Server/qrcode', {
                code: this.code,
            }).then((res) => {
                if (this.unmounted) {
                    return;
                }
                const data = res?.data ?? {};
                const state = Number(data.state);
                if (state === 1) {
                    this.clearTimer();
                    this.$xbcode.useNotify('云端账号登录成功', 'success');
                    if (typeof this.onLogin === 'function') {
                        this.onLogin(data.user || {});
                    }
                    if (typeof this.onRefresh === 'function') {
                        this.onRefresh();
                    }
                    this.$emit('refresh');
                    this.$emit('close');
                } else if (state === 2) {
                    this.expired = true;
                } else {
                    this.poll();
                }
            }).catch((err) => {
                if (this.unmounted) {
                    return;
                }
                this.expired = true;
                this.$xbcode.useNotify(this.errMsg(err), 'warning');
            });
        },
        errMsg(err) {
            return err?.response?.data?.msg ?? err?.msg ?? err?.message ?? '请求失败';
        },
    },
}
</script>

<style lang="scss" scoped>
.login-container {
    height: 100%;
    padding: 20px;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 14px;

    .qrcode-box {
        position: relative;
        width: 240px;
        height: 280px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #ebeef5;
        border-radius: 8px;
        background-color: #fff;
        overflow: hidden;

        .qrcode-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .qrcode-loading {
            width: 100%;
            height: 100%;
        }

        .qrcode-mask {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            cursor: pointer;
            font-size: 14px;
            color: #fff;
            background-color: rgba(0, 0, 0, 0.62);
        }
    }

    .tips {
        text-align: center;

        .main-tip {
            font-size: 14px;
            color: #303133;
        }

        .mock-tip {
            margin-top: 6px;
            font-size: 12px;
            color: #e6a23c;
        }

        .sub-tip {
            margin-top: 6px;
            font-size: 12px;
            color: #909399;
        }
    }

    .actions {
        margin-top: -4px;
    }
}
</style>
