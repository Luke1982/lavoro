import { CalendarDaysIcon, CalendarIcon, ChartColumnIcon, ChartPieIcon, FileTextIcon, MapIcon, MapPinnedIcon, PhoneCallIcon } from '@lucide/vue';
import KpiTile from '@/Components/Dashboard/KpiTile.vue';
import AgendaWidget from '@/Components/Dashboard/Widgets/AgendaWidget.vue';
import OpenOrdersWidget from '@/Components/Dashboard/Widgets/OpenOrdersWidget.vue';
import OpenTicketsWidget from '@/Components/Dashboard/Widgets/OpenTicketsWidget.vue';
import PlannedMapWidget from '@/Components/Dashboard/Widgets/PlannedMapWidget.vue';
import RecentOrdersWidget from '@/Components/Dashboard/Widgets/RecentOrdersWidget.vue';
import ServiceMapWidget from '@/Components/Dashboard/Widgets/ServiceMapWidget.vue';
import UpcomingInspectionsWidget from '@/Components/Dashboard/Widgets/UpcomingInspectionsWidget.vue';

/**
 * How each tile is drawn. Which tiles exist, who may place them and how large
 * they start is the server's (DashboardWidgets); this only knows the drawing.
 *
 * `tour` is the spot the rondleiding points at: the first tile of a group.
 */
const KPI = { component: KpiTile, icon: ChartColumnIcon, tour: 'dashboard.kpis' };

export const WIDGETS = {
    'kpi.orders_created': KPI,
    'kpi.planned_hours': KPI,
    'kpi.open_tickets': KPI,
    'kpi.orders_closed': KPI,
    'kpi.tickets_within_week': KPI,
    open_orders: { component: OpenOrdersWidget, icon: ChartPieIcon, tour: 'dashboard.blocks' },
    planned_map: { component: PlannedMapWidget, icon: MapIcon, tour: 'dashboard.blocks' },
    agenda: { component: AgendaWidget, icon: CalendarIcon, tour: 'dashboard.blocks' },
    upcoming_inspections: { component: UpcomingInspectionsWidget, icon: CalendarDaysIcon, tour: 'dashboard.lists' },
    recent_orders: { component: RecentOrdersWidget, icon: FileTextIcon, tour: 'dashboard.lists' },
    open_tickets: { component: OpenTicketsWidget, icon: PhoneCallIcon, tour: 'dashboard.lists' },
    service_map: { component: ServiceMapWidget, icon: MapPinnedIcon, tour: 'dashboard.service_map' },
};

/**
 * The data a tile draws, out of the page props. The teltegels share one list
 * and each picks its own out of it.
 */
export const dataFor = (key, meta, props) => {
    const data = props[meta.prop];

    if (data == null) return null;

    if (key.startsWith('kpi.')) {
        return data.find((kpi) => kpi.key === key.slice(4)) ?? null;
    }

    return data;
};

/** The props a tile component takes: a teltegel wants its kpi and the dates of the period, the rest `data`. */
export const propsFor = (key, data, context) => (key.startsWith('kpi.')
    ? { kpi: data, dates: context.trendDates }
    : { data });
