// Inisialisasi grafik dashboard.
// Taruh file grafik di:
//   resources/js/components/chart/dashboard/<nama>.js   -> <div data-dashboard-chart="<nama>" data-config='{...}'>
// Tiap file meng-export default function (el) yang memanggil mountChart() dari ./helpers.
const dashboardCharts = import.meta.glob("./dashboard/*.js");

export const initCharts = () => {
    document.querySelectorAll("[data-dashboard-chart]").forEach((el) => {
        const load = dashboardCharts[`./dashboard/${el.dataset.dashboardChart}.js`];
        if (load) load().then((module) => module.default(el));
    });
};

export default initCharts;
