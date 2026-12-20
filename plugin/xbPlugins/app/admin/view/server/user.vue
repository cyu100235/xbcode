<template>
    <div class="user-container">
        <template v-if="user">
            <div class="user-info">
                <el-avatar :size="56" :src="user.avatar || ''">{{ nicknameFirst }}</el-avatar>
                <div class="meta">
                    <div class="nickname">{{ user.nickname || user.username || '云端账号' }}</div>
                    <div class="username">账号：{{ user.username || '-' }}</div>
                    <div class="uid" v-if="user.id">ID：{{ user.id }}</div>
                </div>
            </div>
            <div class="actions">
                <el-button type="danger" plain :loading="loading" @click="logout">退出登录</el-button>
            </div>
        </template>
        <div class="loading" v-else v-loading="true"></div>
    </div>
</template>

<script>
export default {
    props: {
        onLogout: {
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
            user: null,
            loading: false,
        }
    },
    computed: {
        nicknameFirst() {
            const name = this.user?.nickname || this.user?.username || '云';
            return String(name).slice(0, 1);
        },
    },
    mounted() {
        this.getUser();
    },
    methods: {
        getUser() {
            this.$xbcode.useGet('app/xbPlugins/admin/Server/userinfo').then((res) => {
                const data = res?.data;
                this.user = data && data.id ? data : null;
            }).catch((err) => {
                this.$xbcode.useNotify(this.errMsg(err), 'error');
            });
        },
        logout() {
            this.$xbcode.useConfirm('是否确认退出云端账号登录？', 'warning').then(() => {
                this.loading = true;
                this.$xbcode.usePost('app/xbPlugins/admin/Server/logout', {}).then(() => {
                    this.$xbcode.useNotify('退出登录成功', 'success');
                    if (typeof this.onLogout === 'function') {
                        this.onLogout();
                    }
                    if (typeof this.onRefresh === 'function') {
                        this.onRefresh();
                    }
                    this.$emit('refresh');
                    this.$emit('close');
                }).catch((err) => {
                    this.$xbcode.useNotify(this.errMsg(err), 'error');
                }).finally(() => {
                    this.loading = false;
                });
            }).catch(() => {});
        },
        errMsg(err) {
            return err?.response?.data?.msg ?? err?.msg ?? err?.message ?? '请求失败';
        },
    },
}
</script>

<style lang="scss" scoped>
.user-container {
    height: 100%;
    padding: 24px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;

    .user-info {
        display: flex;
        align-items: center;
        gap: 14px;

        .meta {
            display: flex;
            flex-direction: column;
            gap: 2px;

            .nickname {
                font-size: 16px;
                font-weight: 600;
                color: #303133;
            }

            .username,
            .uid {
                font-size: 12px;
                color: #909399;
            }
        }
    }

    .actions {
        flex-shrink: 0;
    }

    .loading {
        width: 100%;
        height: 120px;
    }
}
</style>
