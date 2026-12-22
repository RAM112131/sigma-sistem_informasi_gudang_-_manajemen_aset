const CHART_PALETTE = ['#145C54', '#C97A2B', '#2F6F95', '#5B6B79', '#8A5A2B', '#3E8E7E'];

export function createSuperAdminDashboard({ defaultTab = null } = {}) {
    return {
        activeTab: defaultTab,
        selectedActivity: null,
        chartError: false,
        charts: [],

        init() {
            this.$nextTick(() => {
                this.mountCharts();
            });
        },

        destroy() {
            this.destroyCharts();
        },

        switchTab(tab) {
            this.activeTab = tab;
            this.$nextTick(() => {
                this.charts.forEach((chart) => {
                    chart?.resize();
                });
            });
        },

        openActivity(payload) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return;
            }
            this.selectedActivity = payload;
            this.$dispatch('open-sheet', 'sa-activity-detail');
        },

        destroyCharts() {
            while (this.charts.length > 0) {
                this.charts.pop()?.destroy();
            }
        },

        mountCharts() {
            const root = this.$el;
            if (!root || typeof window.Chart !== 'function') {
                return;
            }

            this.destroyCharts();
            this.chartError = false;

            const dataEl = root.querySelector('[data-sa-chart-data]');
            if (!dataEl) {
                return;
            }

            let chartData = {};
            try {
                chartData = JSON.parse(dataEl.textContent || '{}');
            } catch {
                this.chartError = true;
                return;
            }

            const Chart = window.Chart;
            const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
            const animConfig = prefersReducedMotion ? { animation: false } : { animation: { duration: 250 } };

            const actCanvas = root.querySelector('[data-sa-activity-chart]');
            if (actCanvas && chartData.activity?.has_data) {
                this.charts.push(
                    new Chart(actCanvas, {
                        type: 'bar',
                        data: {
                            labels: chartData.activity.labels || [],
                            datasets: [
                                {
                                    label: 'Log Audit',
                                    data: chartData.activity.values || [],
                                    backgroundColor: 'rgba(20, 92, 84, 0.85)',
                                    borderRadius: 6,
                                    maxBarThickness: 32,
                                },
                            ],
                        },
                        options: {
                            ...animConfig,
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { display: false },
                            },
                            scales: {
                                x: {
                                    grid: { display: false },
                                    ticks: { color: '#5B6B79', font: { size: 11 } },
                                },
                                y: {
                                    beginAtZero: true,
                                    ticks: { color: '#5B6B79', precision: 0, font: { size: 11 } },
                                },
                            },
                        },
                    }),
                );
            }

            const rolesCanvas = root.querySelector('[data-sa-roles-chart]');
            if (rolesCanvas && chartData.roles?.has_data) {
                this.charts.push(
                    new Chart(rolesCanvas, {
                        type: 'doughnut',
                        data: {
                            labels: chartData.roles.labels || [],
                            datasets: [
                                {
                                    data: chartData.roles.values || [],
                                    backgroundColor: CHART_PALETTE,
                                    borderWidth: 2,
                                    borderColor: '#ffffff',
                                },
                            ],
                        },
                        options: {
                            ...animConfig,
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '62%',
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        boxWidth: 10,
                                        boxHeight: 10,
                                        padding: 12,
                                        color: '#5B6B79',
                                        font: { size: 12 },
                                    },
                                },
                            },
                        },
                    }),
                );
            }

            const actionsCanvas = root.querySelector('[data-sa-actions-chart]');
            if (actionsCanvas && chartData.actions?.has_data) {
                this.charts.push(
                    new Chart(actionsCanvas, {
                        type: 'doughnut',
                        data: {
                            labels: chartData.actions.labels || [],
                            datasets: [
                                {
                                    data: chartData.actions.values || [],
                                    backgroundColor: CHART_PALETTE,
                                    borderWidth: 2,
                                    borderColor: '#ffffff',
                                },
                            ],
                        },
                        options: {
                            ...animConfig,
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '62%',
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        boxWidth: 10,
                                        boxHeight: 10,
                                        padding: 12,
                                        color: '#5B6B79',
                                        font: { size: 12 },
                                    },
                                },
                            },
                        },
                    }),
                );
            }

            const topUsersCanvas = root.querySelector('[data-sa-top-users-chart]');
            if (topUsersCanvas && chartData.top_users?.has_data) {
                this.charts.push(
                    new Chart(topUsersCanvas, {
                        type: 'bar',
                        data: {
                            labels: chartData.top_users.labels || [],
                            datasets: [
                                {
                                    label: 'Jumlah Aktivitas',
                                    data: chartData.top_users.values || [],
                                    backgroundColor: 'rgba(20, 92, 84, 0.85)',
                                    borderRadius: 6,
                                    maxBarThickness: 28,
                                },
                            ],
                        },
                        options: {
                            ...animConfig,
                            responsive: true,
                            maintainAspectRatio: false,
                            indexAxis: 'y',
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    callbacks: {
                                        label: (ctx) =>
                                            `${new Intl.NumberFormat('id-ID').format(ctx.parsed.x || 0)} aktivitas`,
                                    },
                                },
                            },
                            scales: {
                                x: {
                                    beginAtZero: true,
                                    ticks: { color: '#5B6B79', precision: 0, font: { size: 11 } },
                                },
                                y: {
                                    grid: { display: false },
                                    ticks: { color: '#5B6B79', font: { size: 12 } },
                                },
                            },
                        },
                    }),
                );
            }
        },
    };
}
