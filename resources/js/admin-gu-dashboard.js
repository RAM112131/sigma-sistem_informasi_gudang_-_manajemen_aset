import Chart from 'chart.js/auto';

const chartInstances = [];
let movementChart = null;
let movementVisibility = [true, true];
let movementMetric = 'qty';

export function mountAdminGUDashboard() {
  const dashboard = document.querySelector('[data-admin-gu-dashboard]');
  if (!dashboard) {
    return;
  }

  destroyAdminGUDashboardCharts();

  const dataElement = dashboard.querySelector('[data-admin-gu-chart-data]');
  if (!dataElement) {
    throw new Error('Data grafik dashboard Admin GU tidak ditemukan.');
  }

  let chartData = JSON.parse(dataElement.textContent || '{}');
  const movementCanvas = dashboard.querySelector('[data-admin-gu-movement-chart]');

  if (movementCanvas && chartData.movements?.has_data) {
    movementChart = createMovementChart(movementCanvas, chartData.movements);
  }

  bindMovementChartLegend(dashboard);
  bindMovementMetricToggle(dashboard, () => chartData.movements || {});

  const chartForm = dashboard.querySelector('[data-admin-gu-chart-form]');
  if (chartForm) {
    bindMovementChartFilters(dashboard, chartForm, (movements) => {
      chartData = { ...chartData, movements };
      dataElement.textContent = JSON.stringify(chartData);
    });
  }

  const divisionCanvas = dashboard.querySelector('[data-admin-gu-division-chart]');

  if (divisionCanvas && chartData.divisions?.has_data) {
    chartInstances.push(createDivisionChart(divisionCanvas, chartData.divisions));
  }

  bindDashboardChartTabs(dashboard);
}

function bindDashboardChartTabs(dashboard) {
  const grid = dashboard.querySelector('.gu-analytics-grid');
  const tablist = grid?.querySelector('[role="tablist"][aria-label="Pilih grafik analitik"]');
  const tabs = Array.from(tablist?.querySelectorAll('[data-gu-chart-tab]') || []);
  const panels = Array.from(grid?.querySelectorAll('[data-gu-chart-panel]') || []);

  if (!grid || !tablist || tabs.length === 0 || panels.length === 0) {
    return;
  }

  const activateTab = (selectedTab) => {
    const selectedPanelId = selectedTab.getAttribute('aria-controls');

    tabs.forEach((tab) => {
      const isSelected = tab === selectedTab;
      tab.setAttribute('aria-selected', String(isSelected));
      tab.tabIndex = isSelected ? 0 : -1;
      tab.classList.toggle('is-active', isSelected);
    });

    panels.forEach((panel) => {
      panel.classList.toggle('is-tab-active', panel.id === selectedPanelId);
    });

    window.requestAnimationFrame(() => {
      movementChart?.resize();
      chartInstances.forEach((chart) => chart.resize());
    });
  };

  tablist.onclick = (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }

    const selectedTab = event.target.closest('[data-gu-chart-tab]');
    if (selectedTab && tablist.contains(selectedTab)) {
      activateTab(selectedTab);
    }
  };

  tablist.onkeydown = (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }

    const currentTab = event.target.closest('[data-gu-chart-tab]');
    const currentIndex = tabs.indexOf(currentTab);
    if (currentIndex < 0) {
      return;
    }

    let nextIndex = null;
    if (event.key === 'ArrowRight') {
      nextIndex = (currentIndex + 1) % tabs.length;
    } else if (event.key === 'ArrowLeft') {
      nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
    } else if (event.key === 'Home') {
      nextIndex = 0;
    } else if (event.key === 'End') {
      nextIndex = tabs.length - 1;
    }

    if (nextIndex !== null) {
      event.preventDefault();
      tabs[nextIndex].focus();
      activateTab(tabs[nextIndex]);
    }
  };

  grid.setAttribute('data-gu-chart-tabs-ready', 'true');
  activateTab(tabs.find((tab) => tab.getAttribute('aria-selected') === 'true') || tabs[0]);
}

function createDivisionChart(canvas, divisions) {
  return new Chart(canvas, {
    type: 'bar',
    data: {
      labels: divisions.labels,
      datasets: [{
        label: 'Dokumen pengeluaran',
        data: divisions.values,
        backgroundColor: '#145C54',
        hoverBackgroundColor: '#0F4740',
        borderRadius: 6,
        maxBarThickness: 24,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ? false
        : { duration: 260 },
      indexAxis: 'y',
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#1F2523',
          padding: 12,
          cornerRadius: 10,
          titleFont: { size: 12, weight: '600' },
          bodyFont: { size: 12 },
          callbacks: {
            label: (context) => `${new Intl.NumberFormat('id-ID').format(context.parsed.x)} dokumen`,
          },
        },
      },
      scales: {
        x: {
          beginAtZero: true,
          grid: { color: 'rgba(31, 37, 35, 0.07)', borderDash: [3, 4] },
          title: {
            display: true,
            text: 'Jumlah dokumen',
            color: '#7C8B98',
            font: { size: 10 },
          },
          ticks: {
            color: '#7C8B98',
            padding: 6,
            precision: 0,
            font: { size: 10 },
            callback: (value) => {
              const num = Number(value);
              return Number.isInteger(num)
                ? new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num)
                : '';
            },
          },
        },
        y: {
          grid: { display: false },
          ticks: {
            color: '#5B6B79',
            padding: 6,
            font: { size: 10 },
          },
        },
      },
    },
  });
}

function getMetricDatasets(movements) {
  if (movementMetric === 'value') {
    return {
      incoming: movements.incoming_value || [],
      outgoing: movements.outgoing_value || [],
      incomingTotal: Number(movements.incoming_value_total || 0),
      outgoingTotal: Number(movements.outgoing_value_total || 0),
    };
  }

  return {
    incoming: movements.incoming || [],
    outgoing: movements.outgoing || [],
    incomingTotal: Number(movements.incoming_total || 0),
    outgoingTotal: Number(movements.outgoing_total || 0),
  };
}

function formatMovementMetric(value) {
  if (movementMetric === 'value') {
    return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(value)}`;
  }

  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);
}

function createMovementChart(canvas, movements) {
  const metric = getMetricDatasets(movements);

  return new Chart(canvas, {
    type: 'line',
    data: {
      labels: movements.labels,
      datasets: [
        {
          label: 'Penerimaan',
          data: metric.incoming,
          borderColor: '#145C54',
          backgroundColor: 'rgba(20, 92, 84, 0.12)',
          fill: true,
          tension: 0.38,
          borderWidth: 2.4,
          pointRadius: 3.5,
          pointHoverRadius: 5,
          pointBackgroundColor: '#ffffff',
          pointBorderColor: '#145C54',
          pointBorderWidth: 2,
        },
        {
          label: 'Pengeluaran',
          data: metric.outgoing,
          borderColor: '#C1443C',
          backgroundColor: 'rgba(193, 68, 60, 0.06)',
          fill: false,
          tension: 0.38,
          borderWidth: 2.4,
          pointRadius: 3.5,
          pointHoverRadius: 5,
          pointBackgroundColor: '#ffffff',
          pointBorderColor: '#C1443C',
          pointBorderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ? false
        : { duration: 260 },
      interaction: {
        intersect: false,
        mode: 'index',
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#1F2523',
          padding: 12,
          cornerRadius: 10,
          titleFont: { size: 12, weight: '600' },
          bodyFont: { size: 12 },
          callbacks: {
            label: (context) => {
              const formatted = formatMovementMetric(context.parsed.y);

              return movementMetric === 'value'
                ? `${context.dataset.label}: ${formatted}`
                : `${context.dataset.label}: ${formatted} item`;
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: {
            color: '#7C8B98',
            padding: 6,
            maxRotation: 0,
            autoSkip: true,
            maxTicksLimit: 7,
            font: { size: 10 },
          },
        },
        y: {
          beginAtZero: true,
          ticks: {
            color: '#7C8B98',
            padding: 6,
            font: { size: 10 },
            callback: (value) => {
              const num = Number(value);

              if (!Number.isFinite(num)) {
                return '';
              }

              return movementMetric === 'value'
                ? new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 }).format(num)
                : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(num);
            },
          },
          grid: { color: 'rgba(31, 37, 35, 0.07)', borderDash: [3, 4] },
        },
      },
    },
  });
}

function bindMovementMetricToggle(dashboard, getMovements) {
  const buttons = dashboard.querySelectorAll('[data-chart-metric]');
  const note = dashboard.querySelector('[data-chart-metric-note]');
  if (buttons.length === 0) {
    return;
  }

  buttons.forEach((button) => {
    button.addEventListener('click', () => {
      const nextMetric = button.dataset.chartMetric === 'value' ? 'value' : 'qty';
      if (nextMetric === movementMetric) {
        return;
      }

      movementMetric = nextMetric;
      buttons.forEach((btn) => {
        const active = btn.dataset.chartMetric === movementMetric;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', String(active));
      });

      if (note) {
        note.textContent = movementMetric === 'value'
          ? 'Nilai penerimaan (Netto/Cost) dan pengeluaran (HPP harian) per tanggal.'
          : 'Jumlah barang masuk dan keluar per tanggal.';
      }

      const movements = getMovements();
      const metric = getMetricDatasets(movements);
      const inEl = dashboard.querySelector('[data-chart-incoming-total]');
      const outEl = dashboard.querySelector('[data-chart-outgoing-total]');
      if (inEl) inEl.textContent = formatMovementMetric(metric.incomingTotal);
      if (outEl) outEl.textContent = formatMovementMetric(metric.outgoingTotal);

      if (movementChart) {
        movementChart.data.datasets[0].data = metric.incoming;
        movementChart.data.datasets[1].data = metric.outgoing;
        movementChart.update();
      }
    });
  });
}

function bindMovementChartLegend(dashboard) {
  dashboard.querySelectorAll('[data-chart-dataset-toggle]').forEach((button) => {
    const datasetIndex = Number(button.dataset.chartDatasetToggle);

    button.addEventListener('click', () => {
      movementVisibility[datasetIndex] = !movementVisibility[datasetIndex];
      updateMovementLegendButtons(dashboard);

      if (movementChart) {
        movementChart.setDatasetVisibility(datasetIndex, movementVisibility[datasetIndex]);
        movementChart.update();
      }
    });
  });

  updateMovementLegendButtons(dashboard);
}

function updateMovementLegendButtons(dashboard) {
  dashboard.querySelectorAll('[data-chart-dataset-toggle]').forEach((button) => {
    const datasetIndex = Number(button.dataset.chartDatasetToggle);
    const isVisible = movementVisibility[datasetIndex];
    const direction = datasetIndex === 0 ? 'masuk' : 'keluar';

    button.setAttribute('aria-pressed', String(isVisible));
    button.setAttribute(
      'aria-label',
      `${isVisible ? 'Sembunyikan' : 'Tampilkan'} data barang ${direction}`,
    );
    button.classList.toggle('is-active', isVisible);
  });
}

function bindMovementChartFilters(dashboard, form, updateChartData) {
  const periodInput = form.querySelector('[data-chart-period]');
  const applyButton = form.querySelector('[data-chart-apply]');
  const startDate = form.querySelector('[data-chart-start-date]');
  const endDate = form.querySelector('[data-chart-end-date]');
  const errorMessage = dashboard.querySelector('[data-chart-filter-error]');
  const statusMessage = dashboard.querySelector('[data-chart-filter-status]');
  let activeRequest = null;
  let statusTimeout = null;
  let appliedRangeKey = `${startDate.value}|${endDate.value}`;
  const currentRangeKey = () => `${startDate.value}|${endDate.value}`;

  const setLoading = (isLoading) => {
    form.setAttribute('aria-busy', String(isLoading));
    applyButton.disabled = isLoading || currentRangeKey() === appliedRangeKey;
  };

  const updateMovementChart = (movements) => {
    const chartPanel = dashboard.querySelector('[data-movement-chart-panel]');
    const chartFooter = dashboard.querySelector('[data-movement-chart-footer]');
    const emptyState = dashboard.querySelector('[data-movement-chart-empty]');
    const canvas = dashboard.querySelector('[data-admin-gu-movement-chart]');

    chartPanel.hidden = !movements.has_data;
    chartFooter.hidden = !movements.has_data;
    emptyState.hidden = movements.has_data;

    if (!movements.has_data) {
      movementChart?.destroy();
      movementChart = null;

      return;
    }

    const metric = getMetricDatasets(movements);
    dashboard.querySelector('[data-chart-incoming-total]').textContent = formatMovementMetric(metric.incomingTotal);
    dashboard.querySelector('[data-chart-outgoing-total]').textContent = formatMovementMetric(metric.outgoingTotal);

    if (movementChart) {
      movementChart.data.labels = movements.labels;
      movementChart.data.datasets[0].data = metric.incoming;
      movementChart.data.datasets[1].data = metric.outgoing;
      movementVisibility.forEach((isVisible, index) => {
        movementChart.setDatasetVisibility(index, isVisible);
      });
      movementChart.update();

      return;
    }

    movementChart = createMovementChart(canvas, movements);
    movementVisibility.forEach((isVisible, index) => {
      movementChart.setDatasetVisibility(index, isVisible);
    });
    movementChart.update();
  };

  const applyFilter = async () => {
    activeRequest?.abort();
    activeRequest = null;
    setLoading(false);

    if (!form.reportValidity()) {
      return;
    }

    if (startDate.value > endDate.value) {
      errorMessage.textContent = 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.';
      errorMessage.hidden = false;
      statusMessage.hidden = true;
      statusMessage.textContent = '';
      endDate.focus();

      return;
    }

    const selectedDays = (Date.parse(endDate.value) - Date.parse(startDate.value)) / 86400000 + 1;
    if (selectedDays > 90) {
      errorMessage.textContent = 'Rentang grafik paling lama 90 hari.';
      errorMessage.hidden = false;
      statusMessage.hidden = true;
      statusMessage.textContent = '';
      endDate.focus();

      return;
    }

    const request = new AbortController();
    activeRequest = request;

    if (statusTimeout !== null) {
      window.clearTimeout(statusTimeout);
      statusTimeout = null;
    }

    errorMessage.hidden = true;
    errorMessage.textContent = '';
    statusMessage.hidden = false;
    statusMessage.textContent = 'Memuat grafik...';
    const query = new URLSearchParams(new FormData(form));
    setLoading(true);

    try {
      const response = await fetch(`${form.action}?${query.toString()}`, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        signal: request.signal,
      });
      let payload;

      try {
        payload = await response.json();
      } catch {
        throw new Error('Respons server tidak dapat dibaca. Coba lagi.');
      }

      if (!response.ok) {
        const validationMessages = Object.values(payload.errors || {}).flat();
        throw new Error(validationMessages.join(' ') || payload.message || 'Grafik gagal diperbarui. Coba lagi.');
      }

      startDate.value = payload.chartRange.start_date;
      endDate.value = payload.chartRange.end_date;
      appliedRangeKey = currentRangeKey();
      periodInput.value = payload.chartRange.period;
      updateChartData(payload.movements);
      updateMovementChart(payload.movements);
      const currentUrl = new URL(window.location.href);
      currentUrl.searchParams.set('period', payload.chartRange.period);
      if (payload.chartRange.period === 'custom') {
        currentUrl.searchParams.set('start_date', payload.chartRange.start_date);
        currentUrl.searchParams.set('end_date', payload.chartRange.end_date);
      } else {
        currentUrl.searchParams.delete('start_date');
        currentUrl.searchParams.delete('end_date');
      }
      window.history.replaceState({}, '', currentUrl);
      statusMessage.textContent = 'Grafik diperbarui.';
      statusTimeout = window.setTimeout(() => {
        statusMessage.hidden = true;
        statusMessage.textContent = '';
        statusTimeout = null;
      }, 1500);
    } catch (error) {
      if (error.name === 'AbortError') {
        return;
      }

      errorMessage.textContent = error.message || 'Grafik gagal diperbarui. Coba lagi.';
      errorMessage.hidden = false;
      statusMessage.hidden = true;
      statusMessage.textContent = '';
    } finally {
      if (activeRequest === request) {
        activeRequest = null;
        setLoading(false);
      }
    }
  };

  const markRangeChanged = () => {
    activeRequest?.abort();
    activeRequest = null;
    setLoading(false);
    if (statusTimeout !== null) {
      window.clearTimeout(statusTimeout);
      statusTimeout = null;
    }
    periodInput.value = 'custom';
    errorMessage.hidden = true;
    errorMessage.textContent = '';
    statusMessage.hidden = false;
    statusMessage.textContent = 'Rentang tanggal berubah. Tekan Terapkan untuk memperbarui grafik.';
  };

  [startDate, endDate].forEach((dateInput) => {
    dateInput.addEventListener('click', () => {
      if (typeof dateInput.showPicker === 'function') {
        dateInput.showPicker();
      }
    });
  });

  startDate.addEventListener('change', () => {
    markRangeChanged();
  });

  endDate.addEventListener('change', () => {
    markRangeChanged();
  });

  form.querySelectorAll('[data-chart-preset]').forEach((button) => {
    button.addEventListener('click', () => {
      const preset = button.dataset.chartPreset === 'month' ? 'month' : 'week';
      periodInput.value = preset;
      form.querySelectorAll('[data-chart-preset]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.dataset.chartPreset === preset);
      });
      applyFilter();
    });
  });

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    periodInput.value = 'custom';
    form.querySelectorAll('[data-chart-preset]').forEach((btn) => btn.classList.remove('is-active'));
    applyFilter();
  });

  setLoading(false);
}

function destroyAdminGUDashboardCharts() {
  movementChart?.destroy();
  movementChart = null;
  chartInstances.forEach((chart) => chart.destroy());
  chartInstances.length = 0;
  movementVisibility = [true, true];
  movementMetric = 'qty';
}

document.addEventListener('turbo:before-cache', destroyAdminGUDashboardCharts);
