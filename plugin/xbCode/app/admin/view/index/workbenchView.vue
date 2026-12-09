<template>
    <div class="workbench-container" :class="{ 'is-ready': pageReady }">
        <!-- 版本信息/今日数据 -->
        <div class="version-today">
            <!-- 版本信息 -->
            <div class="version-container">
                <div class="header-title">{{ t('版本信息') }}</div>
                <div class="content">
                    <div class="item">
                        <div class="xb-title">{{ t('平台名称') }}</div>
                        <div class="value">
                            {{ systemData?.web_name || 'XBCode' }}
                        </div>
                    </div>
                    <div class="item">
                        <div class="xb-title">{{ t('当前版本') }}</div>
                        <div class="value">
                            {{ systemData?.web_version || '1.0.0' }}
                        </div>
                    </div>
                    <div class="item">
                        <div class="xb-title">{{ t('获取渠道') }}</div>
                        <div class="value buttons">
                            <el-button type="primary" size="small" @click="hanldUrl('http://xbcode.net')">
                                {{ t('官方网站') }}
                            </el-button>
                            <el-button type="warning" size="small" @click="hanldUrl('http://xbcode.net')">
                                {{ t('使用文档') }}
                            </el-button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 今日数据 -->
            <div class="today-container">
                <div class="title-container">
                    <div class="xb-title">{{ t('今日数据') }}</div>
                    <div class="update-time">
                        {{ t('本数据实时更新') }}
                    </div>
                </div>
                <div class="content">
                    <div class="item" v-for="(item, index) in todayStats" :key="index" :style="{ '--delay': (index * 90) + 'ms' }">
                        <div class="xb-title">{{ item.label }}</div>
                        <div class="value" :class="{ counting: counting, money: item.money }">{{ formatNumber(todayDisplay[index], item.money) }}</div>
                        <div class="sum">{{ t('总') }}：{{ formatNumber(todayTotalDisplay[index], item.money) }}</div>
                    </div>
                </div>
            </div>
        </div>
        <!-- 核心配置/常用功能 -->
        <div class="core-common">
            <!-- 核心配置 -->
            <div class="core-container">
                <div class="header-title">{{ t('核心配置') }}</div>
                <div class="content">
                    <div class="item" v-for="(item, index) in coreMenus" :key="index" :style="{ '--delay': (index * 70) + 'ms' }" @click="hanldUrl(item.path)">
                        <img class="icon" :src="item.icon" v-if="item.icon" />
                        <div class="xb-title">{{ item.title }}</div>
                    </div>
                </div>
            </div>
            <!-- 常用功能 -->
            <div class="common-container">
                <div class="header-title">{{ t('常用功能') }}</div>
                <div class="content">
                    <div class="item" v-for="(item, index) in commonMenus" :key="index" :style="{ '--delay': (index * 70) + 'ms' }" @click="hanldUrl(item.path)">
                        <img class="icon" :src="item.icon" v-if="item.icon" />
                        <div class="xb-title">{{ item.title }}</div>
                    </div>
                </div>
            </div>
        </div>
        <!-- 访问量趋势图/销售额趋势图 -->
        <div class="visit-sale">
            <!-- 访问量趋势图 -->
            <div class="visit-container">
                <div class="title-container">
                    <div class="xb-title">{{ t('访问量趋势图') }}</div>
                    <div class="desc">{{ t('本数据实时更新') }}</div>
                </div>
                <div class="content">
                    <div class="action" @click="hanldSwitchVisits">
                        <XbIcons icon="TurnOff" size="24" v-if="switchVisits" />
                        <XbIcons icon="Open" size="24" v-else="switchVisits" />
                    </div>
                    <div id="visit-cake"></div>
                </div>
            </div>
            <!-- 用户注册来源 -->
            <div class="sale-container">
                <div class="title-container">
                    <div class="xb-title">{{ t('用户注册来源图') }}</div>
                    <div class="desc">{{ t('本数据实时更新') }}</div>
                </div>
                <div class="content">
                    <div id="register"></div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
let visitEcharts = null
let saleEcharts = null
export default {
    props: {
        componentId: String
    },
    data() {
        return {
            systemData: null,
            // 是否切换访问量趋势图 true: 柱状图 false: 折线图
            switchVisits: false,
            // 是否移动端窄屏（<768px），用于图表适配
            isNarrowScreen: false,
            // 今日数据当前展示值（滚动动画过程中不断更新）
            todayDisplay: [0, 0, 0, 0],
            // 今日数据「总」当前展示值
            todayTotalDisplay: [0, 0, 0, 0],
            // 今日数据今日值（动画目标值，占位示例，接入真实数据后替换）
            todayValues: [1280, 32, 16, 582],
            // 今日数据累计值（动画目标值，占位示例，接入真实数据后替换）
            todayTotals: [25600, 986, 1280, 15680],
            // 数字是否仍在滚动（用于滚动时的强调样式）
            counting: false,
            // 入场动画是否已就绪
            pageReady: false,
        }
    },
    watch: {
        // 数据变化后重新滚动增长
        todayValues: {
            handler() {
                this.startCounter()
            },
            deep: true,
        },
        todayTotals: {
            handler() {
                this.startCounter()
            },
            deep: true,
        },
    },
    created() {
        // 数字滚动动画的 requestAnimationFrame 句柄
        this.countRafId = null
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
        // 核心配置菜单
        coreMenus() {
            this.locale
            return [
                {
                    title: this.t('网站配置'),
                    icon: '/app/xbCode/static/image/workbench/web.png',
                    path: '/app/xbCode/admin/Setting/system',
                },
                {
                    title: this.t('上传设置'),
                    icon: '/app/xbCode/static/image/workbench/upload.png',
                    path: '/app/xbUpload/admin/Engine/index',
                },
                {
                    title: this.t('账号管理'),
                    icon: '/app/xbCode/static/image/workbench/auth.png',
                    path: '/app/xbCode/admin/Admin/index',
                },
                {
                    title: this.t('角色管理'),
                    icon: '/app/xbCode/static/image/workbench/role.png',
                    path: '/app/xbCode/admin/AdminRole/index',
                },
            ]
        },
        // 常用功能菜单
        commonMenus() {
            this.locale
            return [
                {
                    title: this.t('插件管理'),
                    icon: '/app/xbCode/static/image/workbench/log.png',
                    path: '/app/xbCode/admin/Plugins/index',
                },
            ]
        },
        // 今日数据指标定义
        todayStats() {
            this.locale
            return [
                { label: this.t('销售额'), money: true },
                { label: this.t('成交订单'), money: false },
                { label: this.t('新增用户'), money: false },
                { label: this.t('新增访问量'), money: false },
            ]
        },
    },
    mounted() {
        this.systemData = this.$xbcode.siteApp.siteInfo
        this.isNarrowScreen = window.innerWidth <= 767
        // 数字滚动增长
        this.startCounter()
        // 入场动画：等首帧样式生效后再切换状态，确保 transition 正常触发
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                this.pageReady = true
            })
        })
        this.$nextTick(() => {
            setTimeout(() => {
                // 初始化访问量趋势图（折线图）
                this.initLineChart()
                // 初始化用户注册来源图
                this.registerEcharts()
            }, 500)
        })
        // 监听窗口尺寸变化，重绘图表（适配移动端/平板端）
        window.addEventListener('resize', this.handleResize)
    },
    beforeUnmount() {
        window.removeEventListener('resize', this.handleResize)
        if (this.countRafId) {
            cancelAnimationFrame(this.countRafId)
            this.countRafId = null
        }
    },
    methods: {
        // 千分位数字格式化，money 为真时保留两位小数
        formatNumber(value, money = false) {
            const num = Number(value || 0)
            const fixed = money ? num.toFixed(2) : String(Math.round(num))
            const [int, decimal] = fixed.split('.')
            const intText = int.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
            return decimal ? `${intText}.${decimal}` : intText
        },
        // 数字从 0 滚动增长到目标值（缓出曲线，先快后慢）
        startCounter(duration = 1200) {
            if (this.countRafId) cancelAnimationFrame(this.countRafId)
            const todayTargets = this.todayValues.map((v) => Number(v || 0))
            const totalTargets = this.todayTotals.map((v) => Number(v || 0))
            const startTime = performance.now()
            const easeOut = (p) => 1 - Math.pow(1 - p, 3)
            const step = (now) => {
                const progress = Math.min((now - startTime) / duration, 1)
                const ratio = easeOut(progress)
                this.todayDisplay = todayTargets.map((v) => v * ratio)
                this.todayTotalDisplay = totalTargets.map((v) => v * ratio)
                this.counting = progress < 1
                if (progress < 1) {
                    this.countRafId = requestAnimationFrame(step)
                } else {
                    // 收尾时对齐目标值，避免浮点误差
                    this.todayDisplay = todayTargets
                    this.todayTotalDisplay = totalTargets
                    this.countRafId = null
                }
            }
            this.countRafId = requestAnimationFrame(step)
        },
        // 窗口尺寸变化时重绘图表
        handleResize() {
            if (visitEcharts) visitEcharts.resize()
            if (saleEcharts) saleEcharts.resize()
            // 跨越移动端断点时重新应用注册来源图配置
            const isNarrow = window.innerWidth <= 767
            if (isNarrow !== this.isNarrowScreen) {
                this.isNarrowScreen = isNarrow
                if (saleEcharts) saleEcharts.setOption(this.getRegisterOption(), true)
            }
        },
        // 切换访问量趋势图
        hanldSwitchVisits() {
            this.switchVisits = !this.switchVisits
            if (this.switchVisits) {
                // 切换柱状图
                this.columnar()
            } else {
                // 切换折线图
                this.lineChart()
            }
        },
        // 获取访问量趋势图数据
        getVisitData() {
            const t = this.t
            return {
                xAxis: {
                    type: 'category',
                    data: [t('11月01日'), t('11月02日'), t('11月03日'), t('11月04日'), t('11月05日'), t('11月06日'), t('11月07日')]
                },
                yAxis: {
                    type: 'value'
                },
                tooltip: {
                    trigger: 'axis',
                    axisPointer: {
                        type: 'cross',
                        label: {
                            backgroundColor: '#4B5EFF'
                        }
                    }
                },
                series: [
                    {
                        // 设置数据
                        data: [180, 150, 350, 200, 320, 280, 350],
                        // 设置线条
                        type: 'line',
                        // 设置线条平滑
                        smooth: true,
                        // 设置区域样式
                        areaStyle: {
                            // 设置渐变色
                            color: new this.$xbcode.echarts.graphic.LinearGradient(
                                // 渐变方向：从上到下
                                0, 0, 0, 1,
                                [
                                    { offset: 0, color: '#c9cef7' },
                                    { offset: 1, color: '#4B5EFF' }
                                ]
                            )
                        },
                        // 设置柱状样式
                        itemStyle: {
                            // 设置左上、右上、右下、左下的圆角
                            borderRadius: [30, 30, 0, 0],
                            // 设置柱状颜色
                            // color: '#016eff',
                            // 设置柱状渐变色
                            color: new this.$xbcode.echarts.graphic.LinearGradient(
                                // 渐变方向：从上到下
                                0, 0, 0, 1,
                                [
                                    { offset: 0, color: '#7383F7' },
                                    { offset: 1, color: '#4B5EFF' }
                                ]
                            )
                        }
                    }
                ]
            };
        },
        // 切换访问量趋势图（柱状）
        columnar() {
            const t = this.t
            const option = {
                xAxis: {
                    type: 'category',
                    data: [
                        t('11月01日'),
                        t('11月02日'),
                        t('11月03日'),
                        t('11月04日'),
                        t('11月05日'),
                        t('11月06日'),
                        t('11月07日')
                    ]
                },
                yAxis: {
                    type: 'value'
                },
                series: [
                    {
                        // 设置数据
                        data: [120, 200, 150, 80, 70, 110, 130],
                        // 设置柱状图
                        type: 'bar',
                        // 设置柱状宽度
                        barWidth: 25,
                        // 设置柱状样式
                        itemStyle: {
                            // 设置左上、右上、右下、左下的圆角
                            borderRadius: [30, 30, 0, 0],
                            // 设置柱状颜色
                            // color: '#016eff',
                            // 设置柱状渐变色
                            color: new this.$xbcode.echarts.graphic.LinearGradient(
                                // 渐变方向：从上到下
                                0, 0, 0, 1,
                                [
                                    { offset: 0, color: '#7383F7' },
                                    { offset: 1, color: '#4B5EFF' }
                                ]
                            )
                        }
                    }
                ]
            };
            visitEcharts.setOption(option)
        },
        // 切换访问量趋势图（折线图）
        lineChart() {
            const option = this.getVisitData()
            visitEcharts.setOption(option)
        },
        // 初始化折线图
        initLineChart() {
            const option = this.getVisitData()
            var chartDom = document.getElementById('visit-cake');
            visitEcharts = this.$xbcode.echarts.init(chartDom, null, {
                renderer: 'svg'
            });
            visitEcharts.setOption(option)
        },
        // 获取用户注册来源图配置（移动端窄屏：隐藏图内标题与外置标签，图例移到底部横向排列，缩小饼图）
        getRegisterOption() {
            const t = this.t
            const isNarrow = window.innerWidth <= 767
            var series = [
                {
                    name: 'Access From',
                    type: 'pie',
                    radius: isNarrow ? ['28%', '40%'] : '50%',
                    center: isNarrow ? ['50%', '46%'] : ['50%', '50%'],
                    data: [
                        { value: 1048, name: t('电脑端') },
                        { value: 735, name: t('移动端') },
                        { value: 580, name: t('微信小程序') },
                        { value: 484, name: t('微信公众号') },
                        { value: 300, name: 'APP' }
                    ],
                    // 窄屏隐藏外置标签与引导线，避免文字在扇形上重叠，改由图例+tooltip 展示
                    label: {
                        show: !isNarrow
                    },
                    labelLine: {
                        show: !isNarrow
                    },
                    emphasis: {
                        itemStyle: {
                            shadowBlur: 10,
                            shadowOffsetX: 0,
                            shadowColor: 'rgba(0, 0, 0, 0.5)'
                        }
                    }
                }
            ];
            const option = {
                title: {
                    text: t('用户注册来源'),
                    subtext: isNarrow ? '' : t('以下数据仅供参考'),
                    show: !isNarrow,
                    left: 'center',
                    textStyle: {
                        fontSize: isNarrow ? 13 : 18
                    }
                },
                tooltip: {
                    trigger: 'item'
                },
                legend: isNarrow
                    ? {
                        orient: 'horizontal',
                        left: 'center',
                        bottom: 4,
                        itemWidth: 10,
                        itemHeight: 10,
                        itemGap: 6,
                        textStyle: {
                            fontSize: 11
                        }
                    }
                    : {
                        orient: 'vertical',
                        left: 'left'
                    },
                series: series
            };
            return option
        },
        // 初始化用户注册来源图
        registerEcharts() {
            const option = this.getRegisterOption()
            var chartDom = document.getElementById('register');
            saleEcharts = this.$xbcode.echarts.init(chartDom, null, {
                renderer: 'svg'
            });
            saleEcharts.setOption(option)
        },
        // 跳转页面
        hanldUrl(url) {
            // 检测是否链接
            if (url.includes('http://') || url.includes('https://')) {
                window.open(url)
                return
            }
            this.$router.push({
                path: url,
                query: {
                    redirect: this.$route.fullPath
                },
            })
        },
    },
}
</script>

<style lang="scss" scoped>
.workbench-container {
    height: 100%;
    display: flex;
    gap:15px;
    flex-direction: column;

    // ==================== 入场动画 ====================
    // 卡片初始下沉透明，加上 is-ready 后依次过渡入场
    .version-container,
    .today-container,
    .core-container,
    .common-container,
    .visit-container,
    .sale-container {
        opacity: 0;
        transform: translateY(18px);
        transition: opacity .55s cubic-bezier(.22, 1, .36, 1), transform .55s cubic-bezier(.22, 1, .36, 1);
    }

    .visit-container,
    .sale-container {
        transition-duration: .6s;
    }

    &.is-ready {

        .version-container,
        .today-container,
        .core-container,
        .common-container,
        .visit-container,
        .sale-container {
            opacity: 1;
            transform: translateY(0);
        }

        .today-container {
            transition-delay: .08s;
        }

        .core-container,
        .common-container {
            transition-delay: .16s;
        }

        // 子项优先级需高于下方嵌套的基础规则（均含 id 前缀，靠多一层类名取胜）
        .version-today .today-container .content .item {
            opacity: 1;
            transform: translateY(0);
        }

        .core-common .core-container .content .item,
        .core-common .common-container .content .item {
            opacity: 1;
            transform: translateY(0);
        }

        .visit-container,
        .sale-container {
            transition-delay: .24s;
        }
    }

    .version-today {
        display: flex;
        justify-content: space-between;
        gap: 15px;

        .version-container {
            width: 420px;
            flex: 0 0 auto;
            background-color: #fff;
            font-size: 14px;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .header-title {
                user-select: none;
                padding: 15px;
                border-bottom: 1px solid #f0f0f0;
            }

            .content {
                padding: 15px;
                display: flex;
                flex-direction: column;

                .item {
                    display: flex;
                    justify-content: space-between;
                    padding: 5px 0;

                    .xb-title {
                        display: flex;
                        align-items: center;
                        color: #333;
                    }

                    .value {
                        flex: 1;
                        display: flex;
                        padding-left: 20px;
                        min-width: 0;
                    }

                    // 按钮组：空间不足时自动换行，避免英文长文案溢出卡片
                    .buttons {
                        flex-wrap: wrap;
                        gap: 10px 15px;

                        // 关掉 Element Plus 相邻按钮的默认左间距，改由 gap 控制，换行时不产生缩进
                        .el-button + .el-button {
                            margin-left: 0;
                        }
                    }
                }
            }
        }

        .today-container {
            flex: 1;
            min-width: 0;
            background-color: #fff;
            border-radius: 6px;
            display: flex;
            flex-direction: column;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .title-container {
                padding: 15px;
                display: flex;
                justify-content: space-between;
                border-bottom: 1px solid #f0f0f0;
                font-size: 14px;

                .xb-title {
                    user-select: none;
                }

                .update-time {
                    float: right;
                    font-size: 12px;
                    color: #999;
                }
            }

            .content {
                flex: 1;
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));

                .item {
                    padding: 15px;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: 10px;
                    border-radius: 6px;
                    min-width: 0;
                    opacity: 0;
                    transform: translateY(10px);
                    transition: opacity .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s),
                        transform .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s);

                    .value {
                        font-size: 20px;
                        font-weight: 600;
                        color: #1d2129;
                        font-variant-numeric: tabular-nums;
                        line-height: 1.2;
                        transition: color .3s ease, transform .35s cubic-bezier(.22, 1, .36, 1);

                        &.money {
                            color: var(--el-color-primary, #4B5EFF);
                        }

                        // 滚动过程中数值轻微放大，结束后回落
                        &.counting {
                            transform: scale(1.06);
                            text-shadow: 0 0 12px rgba(75, 94, 255, .28);
                        }
                    }

                    .sum {
                        font-size: 12px;
                        color: #999;
                        white-space: nowrap;
                    }
                }
            }
        }
    }

    .core-common {
        display: flex;
        gap: 15px;

        .core-container {
            flex: 1;
            background-color: #fff;
            font-size: 14px;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .header-title {
                user-select: none;
                padding: 15px;
                border-bottom: 1px solid #f0f0f0;
            }

            .content {
                padding: 15px;
                display: grid;
                grid-template-columns: repeat(6, 1fr);
                gap: 15px;

                .item {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    padding: 15px 0;
                    cursor: pointer;
                    border-radius: 6px;
                    opacity: 0;
                    transform: translateY(10px);
                    transition: color .2s ease, background-color .2s ease,
                        opacity .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s),
                        transform .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s);

                    &:hover {
                        color: var(--el-color-primary);
                        background-color: #f7f8ff;

                        .icon {
                            transform: scale(1.1) rotate(-4deg);
                        }
                    }

                    .icon {
                        width: 40px;
                        height: 40px;
                        border-radius: 6px;
                        transition: transform .3s cubic-bezier(.22, 1, .36, 1);
                    }

                    .xb-title {
                        font-size: 12px;
                        color: #333;
                    }
                }
            }
        }

        .common-container {
            flex: 1;
            background-color: #fff;
            font-size: 14px;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .header-title {
                user-select: none;
                padding: 15px;
                border-bottom: 1px solid #f0f0f0;
            }

            .content {
                padding: 15px;
                display: grid;
                grid-template-columns: repeat(6, 1fr);
                gap: 15px;

                .item {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    padding: 15px 0;
                    cursor: pointer;
                    border-radius: 6px;
                    opacity: 0;
                    transform: translateY(10px);
                    transition: color .2s ease, background-color .2s ease,
                        opacity .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s),
                        transform .45s cubic-bezier(.22, 1, .36, 1) calc(var(--delay, 0ms) + .22s);

                    &:hover {
                        color: var(--el-color-primary);
                        background-color: #f7f8ff;

                        .icon {
                            transform: scale(1.1) rotate(-4deg);
                        }
                    }

                    .icon {
                        width: 40px;
                        height: 40px;
                        border-radius: 6px;
                        transition: transform .3s cubic-bezier(.22, 1, .36, 1);
                    }

                    .xb-title {
                        font-size: 12px;
                        margin-top: 6px;
                        font-weight: normal;
                    }
                }
            }
        }
    }

    .visit-sale {
        flex: 1;
        display: flex;
        gap: 15px;

        .visit-container {
            flex: 1;
            height: 100%;
            background-color: #fff;
            display: flex;
            flex-direction: column;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .title-container {
                display: flex;
                justify-content: space-between;
                border-bottom: 1px solid #f0f0f0;
                padding: 15px;
                user-select: none;

                .xb-title {
                    font-size: 14px;
                }

                .desc {
                    font-size: 12px;
                    color: #999;
                }
            }

            .content {
                flex: 1;
                min-height: 0;
                overflow: hidden;
                position: relative;

                .action {
                    position: absolute;
                    top: 6px;
                    right: 15px;
                    color: #666;
                    cursor: pointer;
                    z-index: 999;
                    transition: color .2s ease, transform .2s ease;

                    &:hover {
                        color: var(--el-color-primary);
                        transform: rotate(12deg) scale(1.1);
                    }
                }

                #visit-pillar {
                    height: 100%;
                }

                #visit-cake {
                    height: 100%;
                }
            }
        }

        .sale-container {
            flex: 1;
            height: 100%;
            background-color: #fff;
            display: flex;
            flex-direction: column;
            box-shadow: 0 1px 2px rgba(29, 33, 41, 0.04);

            .title-container {
                display: flex;
                justify-content: space-between;
                border-bottom: 1px solid #f0f0f0;
                padding: 15px;
                user-select: none;

                .xb-title {
                    font-size: 14px;
                }

                .desc {
                    font-size: 12px;
                    color: #999;
                }
            }

            .content {
                flex: 1;
                min-height: 0;
                padding: 20px;
                overflow: hidden;

                #register {
                    height: 100%;
                }
            }
        }
    }

    // 各卡片标题不换行
    .version-container .content .item .xb-title,
    .today-container .content .item .xb-title,
    .core-container .content .item .xb-title,
    .common-container .content .item .xb-title {
        white-space: nowrap;
    }

    // ==================== 响应式适配 ====================

    // 平板横屏 / 小桌面：992px - 1199px
    @media screen and (max-width: 1199px) {
        .core-common {
            .core-container,
            .common-container {
                .content {
                    grid-template-columns: repeat(4, 1fr);
                }
            }
        }
    }

    // 平板竖屏：768px - 991px
    @media screen and (max-width: 991px) {
        height: 100%;
        overflow-x: hidden;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;

        .version-today,
        .core-common,
        .visit-sale {
            flex: none;
        }

        .version-today {
            flex-direction: column;

            .version-container {
                width: 100%;
                min-width: 0;
                flex: 1 1 auto;
            }

            .today-container {
                .content {
                    grid-template-columns: repeat(2, 1fr);
                }
            }
        }

        .core-common {
            flex-direction: column;

            .core-container,
            .common-container {
                .content {
                    grid-template-columns: repeat(4, 1fr);
                }
            }
        }

        .visit-sale {
            flex-direction: column;

            .visit-container,
            .sale-container {
                flex: none;
                height: 320px;
            }
        }
    }

    // 移动端：< 768px
    @media screen and (max-width: 767px) {
        height: 100%;
        overflow-x: hidden;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;

        .version-today,
        .core-common,
        .visit-sale {
            flex: none;
        }

        .version-today {
            flex-direction: column;

            .version-container {
                width: 100%;
                min-width: 0;
                flex: 1 1 auto;
            }

            .today-container {
                .content {
                    grid-template-columns: repeat(2, 1fr);

                    .item {
                        padding: 12px 8px;
                        gap: 6px;

                        .value {
                            font-size: 18px;
                        }
                    }
                }
            }
        }

        .core-common {
            flex-direction: column;

            .core-container,
            .common-container {
                .content {
                    grid-template-columns: repeat(3, 1fr);
                    gap: 10px;
                }
            }
        }

        .visit-sale {
            flex-direction: column;

            .visit-container {
                flex: none;
                height: 260px;
            }

            .sale-container {
                flex: none;
                height: 340px;

                .content {
                    padding: 10px;
                }
            }
        }
    }

    // 用户偏弱化动态效果时直接展示最终状态
    @media (prefers-reduced-motion: reduce) {

        .version-container,
        .today-container,
        .core-container,
        .common-container,
        .visit-container,
        .sale-container,
        .today-container .content .item,
        .core-container .content .item,
        .common-container .content .item {
            opacity: 1 !important;
            transform: none !important;
            transition: none !important;
        }
    }
}
</style>
