<template>
    <div class="market-container">
        <div class="body-container">
            <div class="market-header">
                <div class="left">
                    <div class="tabs">
                        <div class="tab-item" v-for="tab in tabsList" :key="tab.name"
                            :class="{ active: activeType === tab.name }" @click="switchType(tab.name)">
                            <span>{{ tab.label }}</span>
                        </div>
                    </div>
                    <el-input v-model="keyword" class="search-input" placeholder="搜索插件名称、标识或描述" clearable
                        @keyup.enter="getPlugins" @clear="getPlugins" />
                    <el-button type="primary" plain @click="getPlugins">搜索</el-button>
                </div>
                <div class="right">
                    <el-button type="warning" plain :loading="loading" @click="refresh">
                        <template #icon>
                            <XbIcons icon="Refresh" />
                        </template>
                        <span>刷新</span>
                    </el-button>
                    <el-button v-if="user" type="primary" @click="openUser">
                        <template #icon>
                            <XbIcons icon="User" />
                        </template>
                        <span>{{ user.nickname || user.username || '云端账号' }}</span>
                    </el-button>
                    <el-button v-else type="primary" @click="openLogin">
                        <template #icon>
                            <XbIcons icon="User" />
                        </template>
                        <span>登录云端账号</span>
                    </el-button>
                </div>
            </div>
            <div class="market-body">
                <div class="plugin-list" v-if="displayList.length">
                    <el-row :gutter="16">
                        <el-col :xs="24" :sm="12" :md="8" :lg="6" v-for="item in displayList" :key="item.name"
                            class="plugin-col">
                            <el-card class="plugin-card" shadow="hover">
                                <div class="plugin-cover">
                                    <el-image :src="item.preview" fit="cover" class="cover-image">
                                        <template #error>
                                            <div class="image-slot">
                                                <span>{{ item.title ? item.title.slice(0, 1) : '插' }}</span>
                                            </div>
                                        </template>
                                    </el-image>
                                    <div class="plugin-type-badge"
                                        :class="item.type === 'app' ? 'type-app' : 'type-plugin'">
                                        {{ item.type === 'app' ? '应用插件' : '通用插件' }}
                                    </div>
                                    <div class="plugin-mask">
                                        <div class="mask-item">
                                            <XbIcons icon="User" :size="14" />
                                            <span>{{ item.author || '未知作者' }}</span>
                                        </div>
                                        <div class="mask-item">
                                            <XbIcons icon="Stopwatch" :size="14" />
                                            <span>v{{ item.version }}</span>
                                        </div>
                                    </div>
                                    <div class="plugin-home-mask" v-if="item.home_url">
                                        <div class="home" @click="openHome(item)">
                                            <XbIcons icon="Monitor" :size="14" />
                                        </div>
                                    </div>
                                </div>
                                <div class="plugin-info">
                                    <div class="plugin-title-row">
                                        <h3 class="plugin-title" :title="item.title">{{ item.title }}</h3>
                                        <div class="plugin-price">
                                            <span v-if="item.is_free" class="free">免费</span>
                                            <span v-else class="price">￥{{ formatPrice(item.price) }}</span>
                                        </div>
                                    </div>
                                    <el-tooltip effect="dark" :content="item.desc || '暂无描述'" placement="top"
                                        :show-after="200">
                                        <p class="plugin-desc">{{ item.desc || '暂无描述' }}</p>
                                    </el-tooltip>
                                    <div class="plugin-tags">
                                        <el-tag v-if="item.install === '20'" type="success" size="small" effect="plain">
                                            已安装 v{{ item.local_version || item.version }}
                                        </el-tag>
                                        <el-tag v-if="item.update === '20'" type="warning" size="small" effect="plain">
                                            可更新至 v{{ item.version }}
                                        </el-tag>
                                        <el-tag v-if="item.purchased && !item.is_free" type="success" size="small"
                                            effect="plain">已购买</el-tag>
                                        <el-tag v-for="dep in item.dependencies" :key="dep.name" size="small"
                                            :type="dep.purchased ? 'info' : 'danger'" effect="plain"
                                            :title="`依赖通用插件：${dep.title}（${dep.name}）`">
                                            {{ dep.title }}{{ dep.purchased ? '' : ' 未购买' }}
                                        </el-tag>
                                    </div>
                                </div>
                                <div class="plugin-actions">
                                    <el-button v-if="!item.purchased && !item.is_free" type="warning" size="small"
                                        @click="openBuy(item)">
                                        <template #icon>
                                            <XbIcons icon="Sell" />
                                        </template>
                                        <span>购买</span>
                                    </el-button>
                                    <el-button v-if="item.install !== '20' && (item.is_free || item.purchased)"
                                        type="primary" size="small" @click="openInstall(item)">
                                        <template #icon>
                                            <XbIcons icon="Plus" />
                                        </template>
                                        <span>安装</span>
                                    </el-button>
                                    <el-button v-if="item.install === '20' && item.update === '20'" type="success"
                                        size="small" @click="openUpdate(item)">
                                        <template #icon>
                                            <XbIcons icon="Position" />
                                        </template>
                                        <span>更新</span>
                                    </el-button>
                                    <el-button v-if="item.install === '20' && item.update !== '20'" type="info"
                                        size="small" disabled>
                                        <template #icon>
                                            <XbIcons icon="Check" />
                                        </template>
                                        <span>已安装</span>
                                    </el-button>
                                </div>
                            </el-card>
                        </el-col>
                    </el-row>
                </div>
                <div class="empty" v-else>
                    <div class="loading" v-if="loading" v-loading="true"></div>
                    <el-empty v-else description="暂无插件数据" />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    data() {
        return {
            tabsList: [
                { name: 'all', label: '全部' },
                { name: 'plugin', label: '通用插件' },
                { name: 'app', label: '应用插件' },
            ],
            activeType: 'all',
            keyword: '',
            datalist: [],
            loading: true,
            user: null,
        }
    },
    computed: {
        displayList() {
            const keyword = this.keyword.trim().toLowerCase();
            return this.datalist.filter((item) => {
                if (this.activeType !== 'all' && item.type !== this.activeType) {
                    return false;
                }
                if (!keyword) {
                    return true;
                }
                const haystack = `${item.title || ''} ${item.name || ''} ${item.desc || ''}`.toLowerCase();
                return haystack.includes(keyword);
            });
        },
    },
    mounted() {
        this.getUser();
        this.getPlugins();
    },
    methods: {
        getPlugins() {
            this.loading = true;
            const params = {};
            if (this.activeType !== 'all') {
                params.type = this.activeType;
            }
            if (this.keyword.trim() !== '') {
                params.keyword = this.keyword.trim();
            }
            this.$xbcode.useGet('app/xbPlugins/admin/Plugins/index', params).then((res) => {
                this.datalist = res?.data?.items ?? [];
            }).catch((err) => {
                this.$xbcode.useNotify(this.errMsg(err), 'error');
            }).finally(() => {
                this.loading = false;
            });
        },
        getUser() {
            this.$xbcode.useGet('app/xbPlugins/admin/Server/userinfo').then((res) => {
                const data = res?.data;
                this.user = data && data.id ? data : null;
            }).catch(() => {
                this.user = null;
            });
        },
        refresh() {
            this.getUser();
            this.getPlugins();
        },
        switchType(name) {
            if (this.activeType === name) {
                return;
            }
            this.activeType = name;
            this.getPlugins();
        },
        ensureLogin() {
            if (this.user && this.user.id) {
                return true;
            }
            this.$xbcode.useNotify('请先登录云端账号后再操作', 'warning');
            this.openLogin();
            return false;
        },
        openLogin() {
            this.$xbcode.useRemoteModal('app/xbPlugins/admin/Server/login', {}, {
                onLogin: () => {
                    this.getUser();
                    this.getPlugins();
                },
            }, {
                title: '云端账号登录',
                customStyle: {
                    width: '380px',
                    height: '480px',
                },
            });
        },
        openUser() {
            this.$xbcode.useRemoteModal('app/xbPlugins/admin/Server/user', {}, {
                onRefresh: () => {
                    this.getUser();
                    this.getPlugins();
                },
            }, {
                title: '云端账号',
                customStyle: {
                    width: '420px',
                    height: '260px',
                },
            });
        },
        openBuy(item) {
            if (!this.ensureLogin()) {
                return;
            }
            this.$xbcode.useRemoteModal('app/xbPlugins/admin/Plugins/buy', {
                name: item.name,
            }, {
                plugin: item,
                onRefresh: () => {
                    this.getPlugins();
                },
            }, {
                title: `购买「${item.title}」`,
                customStyle: {
                    width: '520px',
                    height: '560px',
                },
            });
        },
        openInstall(item) {
            if (!this.ensureLogin()) {
                return;
            }
            if (!item.purchased && !item.is_free) {
                this.$xbcode.useNotify(`请先购买插件「${item.title}」后再安装`, 'warning');
                this.openBuy(item);
                return;
            }
            const unpaid = (item.dependencies || []).filter((dep) => !dep.purchased);
            if (unpaid.length) {
                this.$xbcode.useNotify(`请先购买通用插件：${unpaid.map((dep) => dep.title).join('、')}`, 'warning');
                return;
            }
            let message = `是否确认安装插件「${item.title}」（v${item.version}）？`;
            if (item.type === 'app' && (item.dependencies || []).length) {
                message += `安装时将自动安装依赖的通用插件：${item.dependencies.map((dep) => dep.title).join('、')}。`;
            }
            this.$xbcode.useConfirm(message, 'warning').then(() => {
                this.$xbcode.useRemoteModal('app/xbPlugins/admin/Plugins/install', {}, {
                    plugin: item,
                    onPrepared: () => {
                        this.openXbInstall(item);
                    },
                }, {
                    title: `准备安装「${item.title}」`,
                    customStyle: {
                        width: '520px',
                        height: '460px',
                    },
                });
            }).catch(() => {});
        },
        openXbInstall(item) {
            // 安装包下载解压完成，直接复用 xbCode 的插件安装流程
            this.$xbcode.useRemoteModal('app/xbCode/admin/Plugins/install', {}, {
                plugin: item,
                onRefresh: () => {
                    this.getPlugins();
                },
            }, {
                title: `正在安装「${item.title}」`,
                customStyle: {
                    width: '520px',
                    height: '50vh',
                },
            });
        },
        openUpdate(item) {
            if (!this.ensureLogin()) {
                return;
            }
            const localVersion = item.local_version || '当前版本';
            this.$xbcode.useConfirm(`是否确认将插件「${item.title}」从 v${localVersion} 更新至 v${item.version}？`, 'warning').then(() => {
                this.$xbcode.useRemoteModal('app/xbPlugins/admin/Plugins/update', {}, {
                    plugin: item,
                    onRefresh: () => {
                        this.getPlugins();
                    },
                }, {
                    title: `正在更新「${item.title}」`,
                    customStyle: {
                        width: '520px',
                        height: '50vh',
                    },
                });
            }).catch(() => {});
        },
        openHome(item) {
            let homeUrl = item?.home_url || '';
            if (!homeUrl) {
                return;
            }
            if (!homeUrl.includes('http')) {
                homeUrl = `${window.location.origin}${homeUrl}`;
            }
            window.open(homeUrl);
        },
        formatPrice(value) {
            return Number(value || 0).toFixed(2);
        },
        errMsg(err) {
            return err?.response?.data?.msg ?? err?.msg ?? err?.message ?? '请求失败';
        },
    },
}
</script>

<style lang="scss" scoped>
.market-container {
    height: 100%;
    box-sizing: border-box;
    overflow: hidden;

    .body-container {
        height: 100%;
        display: flex;
        flex-direction: column;
        background-color: #fff;

        .market-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            border-bottom: 1px solid #e8e8e8;

            .left {
                display: flex;
                align-items: center;
                gap: 12px;
                flex: 1;
                min-width: 0;

                .tabs {
                    display: flex;
                    gap: 4px;

                    .tab-item {
                        padding: 8px 14px;
                        cursor: pointer;
                        font-size: 14px;
                        border-radius: 4px;
                        color: #606266;
                        user-select: none;
                        white-space: nowrap;

                        &:hover {
                            color: var(--el-color-primary);
                            background-color: #f6faff;
                        }

                        &.active {
                            color: var(--el-color-primary);
                            background-color: #f0f7ff;
                            font-weight: 500;
                        }
                    }
                }

                .search-input {
                    width: 260px;
                }
            }

            .right {
                display: flex;
                gap: 10px;
                flex-shrink: 0;
            }
        }

        .market-body {
            flex: 1;
            overflow-y: auto;
            padding: 16px 20px;
            box-sizing: border-box;
            background-color: #f8f9fb;

            .plugin-list {
                .plugin-col {
                    margin-bottom: 16px;

                    .plugin-card {
                        height: 100%;
                        border-radius: 6px;
                        overflow: hidden;
                        transition: all 0.3s ease;

                        &:hover {
                            transform: translateY(-3px);
                            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.1);
                        }

                        :deep(.el-card__body) {
                            padding: 0;
                            display: flex;
                            flex-direction: column;
                            height: 100%;
                        }

                        .plugin-cover {
                            position: relative;
                            width: 100%;
                            height: 10rem;
                            background-color: #f0f2f5;
                            overflow: hidden;

                            .cover-image {
                                width: 100%;
                                height: 100%;
                                display: block;
                            }

                            .image-slot {
                                width: 100%;
                                height: 100%;
                                display: flex;
                                align-items: center;
                                justify-content: center;
                                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                                color: #fff;
                                font-size: 42px;
                                font-weight: 600;
                            }

                            .plugin-type-badge {
                                position: absolute;
                                top: 10px;
                                left: 10px;
                                padding: 3px 10px;
                                border-radius: 4px;
                                font-size: 12px;
                                color: #fff;
                                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);

                                &.type-app {
                                    background: rgba(103, 194, 58, 0.92);
                                }

                                &.type-plugin {
                                    background: rgba(64, 158, 255, 0.92);
                                }
                            }

                            .plugin-home-mask {
                                position: absolute;
                                top: 0;
                                right: 0;

                                .home {
                                    display: flex;
                                    align-items: center;
                                    padding: 6px 8px;
                                    cursor: pointer;
                                    color: #fff;
                                    background-color: rgba(98, 106, 239, 0.9);
                                }
                            }

                            .plugin-mask {
                                position: absolute;
                                bottom: 0;
                                left: 0;
                                right: 0;
                                display: flex;
                                align-items: center;
                                justify-content: space-between;
                                padding: 0 8px;
                                color: #f1f1f1;
                                font-size: 12px;
                                background: rgba(0, 0, 0, 0.45);

                                .mask-item {
                                    display: flex;
                                    align-items: center;
                                    gap: 4px;
                                    padding: 5px 4px;
                                }
                            }

                            // 参考 xbCode 插件页面，按屏幕宽度自适应预览图高度
                            @media screen and (max-width: 575px) {
                                height: 8rem;
                            }

                            @media screen and (min-width: 576px) and (max-width: 767px) {
                                height: 9rem;
                            }

                            @media screen and (min-width: 768px) and (max-width: 991px) {
                                height: 10rem;
                            }

                            @media screen and (min-width: 992px) and (max-width: 1199px) {
                                height: 11rem;
                            }

                            @media screen and (min-width: 1200px) and (max-width: 1399px) {
                                height: 10rem;
                            }

                            @media screen and (min-width: 1400px) and (max-width: 1599px) {
                                height: 13rem;
                            }

                            @media screen and (min-width: 1600px) and (max-width: 1919px) {
                                height: 14rem;
                            }

                            @media screen and (min-width: 1920px) and (max-width: 2559px) {
                                height: 16rem;
                            }

                            @media screen and (min-width: 2560px) {
                                height: 18rem;
                            }
                        }

                        .plugin-info {
                            padding: 14px 14px 8px;
                            display: flex;
                            flex-direction: column;
                            gap: 8px;
                            flex: 1;

                            .plugin-title-row {
                                display: flex;
                                align-items: center;
                                justify-content: space-between;
                                gap: 8px;

                                .plugin-title {
                                    margin: 0;
                                    font-size: 16px;
                                    font-weight: 600;
                                    color: #303133;
                                    overflow: hidden;
                                    text-overflow: ellipsis;
                                    white-space: nowrap;
                                }

                                .plugin-price {
                                    flex-shrink: 0;
                                    font-size: 15px;
                                    font-weight: 600;

                                    .price {
                                        color: var(--el-color-danger);
                                    }

                                    .free {
                                        color: var(--el-color-success);
                                    }
                                }
                            }

                            .plugin-desc {
                                margin: 0;
                                font-size: 13px;
                                color: #606266;
                                line-height: 1.6;
                                overflow: hidden;
                                text-overflow: ellipsis;
                                white-space: nowrap;
                            }

                            .plugin-tags {
                                display: flex;
                                flex-wrap: wrap;
                                gap: 6px;
                                min-height: 24px;
                            }
                        }

                        .plugin-actions {
                            padding: 12px 14px;
                            border-top: 1px solid #f0f0f0;
                            display: flex;
                            flex-wrap: wrap;
                            gap: 8px;
                            align-items: center;
                        }
                    }
                }
            }
        }

        .empty {
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;

            .loading {
                width: 100%;
                height: 200px;
            }
        }
    }
}

@media screen and (min-width: 1200px) and (max-width: 1399px) {
    .market-container .body-container .market-body .plugin-list .plugin-col {
        flex: 0 0 33.33333%;
        max-width: 33.33333%;
    }
}

@media screen and (max-width: 991px) {
    .market-container .body-container .market-header {
        flex-direction: column;
        align-items: stretch;

        .left {
            flex-wrap: wrap;

            .search-input {
                flex: 1;
                width: auto;
            }
        }

        .right {
            justify-content: flex-end;
        }
    }
}
</style>
