document.addEventListener('DOMContentLoaded', () => {
    const flowCanvas = document.getElementById('ordersFlowChart');
    if (flowCanvas) {
        new Chart(flowCanvas, {
            type: 'bar',
            data: {
                labels: JSON.parse(flowCanvas.dataset.labels || '[]'),
                datasets: [
                    {
                        label: 'Opened (Accepted)',
                        data: JSON.parse(flowCanvas.dataset.opened || '[]'),
                        backgroundColor: '#9E90FF',
                        borderRadius: 4,
                    },
                    {
                        label: 'Closed (Completed)',
                        data: JSON.parse(flowCanvas.dataset.closed || '[]'),
                        backgroundColor: '#4BC0C0',
                        borderRadius: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } },
            },
        });
    }

    const catCanvas = document.getElementById('categoryRevenueChart');
    if (catCanvas) {
        new Chart(catCanvas, {
            type: 'bar',
            data: {
                labels: JSON.parse(catCanvas.dataset.labels || '[]'),
                datasets: [
                    {
                        label: 'Revenue ($)',
                        data: JSON.parse(catCanvas.dataset.values || '[]'),
                        backgroundColor: '#705DFB',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } },
            },
        });
    }

    const engCanvas = document.getElementById('engineerWorkloadChart');
    if (engCanvas) {
        new Chart(engCanvas, {
            type: 'bar',
            data: {
                labels: JSON.parse(engCanvas.dataset.labels || '[]'),
                datasets: [
                    {
                        label: 'Completed',
                        data: JSON.parse(engCanvas.dataset.completed || '[]'),
                        backgroundColor: '#4BC0C0',
                        borderRadius: 4,
                    },
                    {
                        label: 'Active',
                        data: JSON.parse(engCanvas.dataset.active || '[]'),
                        backgroundColor: '#9E90FF',
                        borderRadius: 4,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } },
            },
        });
    }
});