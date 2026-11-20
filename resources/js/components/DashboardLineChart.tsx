import {
    LineChart,
    Line,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
} from 'recharts';

interface ChartData {
    name: string;
    revenue: number;
}

interface DashboardLineChartProps {
    data: ChartData[];
}

export default function DashboardLineChart({ data }: DashboardLineChartProps) {
    return (
        <div className="chart-container">
            <h3 className="chart-title">Revenue Over Time</h3>
            <div style={{ width: '100%', height: 300 }}>
                <ResponsiveContainer>
                    <LineChart
                        data={data}
                        margin={{ top: 5, right: 20, bottom: 5, left: 0 }}
                    >
                        <Line
                            type="monotone"
                            dataKey="revenue"
                            stroke="#006c49"
                            strokeWidth={2}
                            activeDot={{ r: 8 }}
                        />
                        <CartesianGrid
                            stroke="#ccc"
                            strokeDasharray="5 5"
                            vertical={false}
                        />
                        <XAxis
                            dataKey="name"
                            tick={{ fontSize: 12, fill: '#64748b' }}
                            axisLine={false}
                            tickLine={false}
                        />
                        <YAxis
                            tick={{ fontSize: 12, fill: '#64748b' }}
                            axisLine={false}
                            tickLine={false}
                            tickFormatter={(val) => `₦${val.toLocaleString()}`}
                        />
                        <Tooltip
                            formatter={(value) => [
                                `₦${Number(value).toLocaleString()}`,
                                'Revenue',
                            ]}
                            contentStyle={{
                                borderRadius: '8px',
                                border: 'none',
                                boxShadow: '0 4px 6px -1px rgb(0 0 0 / 0.1)',
                            }}
                        />
                    </LineChart>
                </ResponsiveContainer>
            </div>

            <style>{`
                .chart-container {
                    background: #fff;
                    border: 1px solid var(--outline-variant);
                    border-radius: 10px;
                    padding: 24px;
                    margin-top: 24px;
                }
                .chart-title {
                    font-size: 16px;
                    font-weight: 600;
                    margin-top: 0;
                    margin-bottom: 24px;
                    color: var(--on-surface);
                }
            `}</style>
        </div>
    );
}
