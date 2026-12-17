/**
 * Lucide icons for the dashboard.
 *
 * Only the icons the views use are bundled; the full set (several hundred KB)
 * is fetched as a separate chunk the first time a page asks for an icon that
 * is not listed here, for example one stored on a flag in the database. So a
 * missing entry costs one extra download, never a blank icon.
 *
 * Icons are imported from their own files, not from 'lucide': its entry point
 * imports every icon, which would put the whole set back in the main bundle.
 * When you use a new icon in a view, import it below (the file is its
 * kebab-case name, or the target of the alias in lucide's iconsAndAliases.js)
 * and add it to `bundled`.
 */

import replaceElement from 'lucide/dist/esm/replaceElement.js';
import AlertCircle from 'lucide/dist/esm/icons/circle-alert.js';
import AlertTriangle from 'lucide/dist/esm/icons/triangle-alert.js';
import ArrowLeft from 'lucide/dist/esm/icons/arrow-left.js';
import ArrowRight from 'lucide/dist/esm/icons/arrow-right.js';
import ArrowRightLeft from 'lucide/dist/esm/icons/arrow-right-left.js';
import BadgeCheck from 'lucide/dist/esm/icons/badge-check.js';
import Bell from 'lucide/dist/esm/icons/bell.js';
import BellOff from 'lucide/dist/esm/icons/bell-off.js';
import Calendar from 'lucide/dist/esm/icons/calendar.js';
import CalendarClock from 'lucide/dist/esm/icons/calendar-clock.js';
import CalendarSync from 'lucide/dist/esm/icons/calendar-sync.js';
import ChartNoAxesColumn from 'lucide/dist/esm/icons/chart-no-axes-column.js';
import ChartNoAxesCombined from 'lucide/dist/esm/icons/chart-no-axes-combined.js';
import Check from 'lucide/dist/esm/icons/check.js';
import ChevronRight from 'lucide/dist/esm/icons/chevron-right.js';
import ChevronsUpDown from 'lucide/dist/esm/icons/chevrons-up-down.js';
import CircleCheck from 'lucide/dist/esm/icons/circle-check.js';
import CircleCheckBig from 'lucide/dist/esm/icons/circle-check-big.js';
import CirclePercent from 'lucide/dist/esm/icons/circle-percent.js';
import CircleX from 'lucide/dist/esm/icons/circle-x.js';
import Clock from 'lucide/dist/esm/icons/clock.js';
import ClockArrowDown from 'lucide/dist/esm/icons/clock-arrow-down.js';
import Construction from 'lucide/dist/esm/icons/construction.js';
import Copy from 'lucide/dist/esm/icons/copy.js';
import Download from 'lucide/dist/esm/icons/download.js';
import Droplets from 'lucide/dist/esm/icons/droplets.js';
import Edit from 'lucide/dist/esm/icons/square-pen.js';
import Eye from 'lucide/dist/esm/icons/eye.js';
import FileDown from 'lucide/dist/esm/icons/file-down.js';
import FileText from 'lucide/dist/esm/icons/file-text.js';
import FileUp from 'lucide/dist/esm/icons/file-up.js';
import Filter from 'lucide/dist/esm/icons/funnel.js';
import Flag from 'lucide/dist/esm/icons/flag.js';
import HardHat from 'lucide/dist/esm/icons/hard-hat.js';
import Headset from 'lucide/dist/esm/icons/headset.js';
import House from 'lucide/dist/esm/icons/house.js';
import Image from 'lucide/dist/esm/icons/image.js';
import Info from 'lucide/dist/esm/icons/info.js';
import Layers from 'lucide/dist/esm/icons/layers.js';
import LayoutDashboard from 'lucide/dist/esm/icons/layout-dashboard.js';
import List from 'lucide/dist/esm/icons/list.js';
import ListTodo from 'lucide/dist/esm/icons/list-todo.js';
import Lock from 'lucide/dist/esm/icons/lock.js';
import Map from 'lucide/dist/esm/icons/map.js';
import MapPin from 'lucide/dist/esm/icons/map-pin.js';
import NotebookPen from 'lucide/dist/esm/icons/notebook-pen.js';
import OctagonAlert from 'lucide/dist/esm/icons/octagon-alert.js';
import Pause from 'lucide/dist/esm/icons/pause.js';
import Pencil from 'lucide/dist/esm/icons/pencil.js';
import PieChart from 'lucide/dist/esm/icons/chart-pie.js';
import Play from 'lucide/dist/esm/icons/play.js';
import Plus from 'lucide/dist/esm/icons/plus.js';
import RefreshCw from 'lucide/dist/esm/icons/refresh-cw.js';
import Save from 'lucide/dist/esm/icons/save.js';
import ScanLine from 'lucide/dist/esm/icons/scan-line.js';
import Search from 'lucide/dist/esm/icons/search.js';
import Settings from 'lucide/dist/esm/icons/settings.js';
import ShieldCheck from 'lucide/dist/esm/icons/shield-check.js';
import SlidersHorizontal from 'lucide/dist/esm/icons/sliders-horizontal.js';
import Smartphone from 'lucide/dist/esm/icons/smartphone.js';
import SquareArrowOutUpRight from 'lucide/dist/esm/icons/square-arrow-out-up-right.js';
import ThumbsUp from 'lucide/dist/esm/icons/thumbs-up.js';
import Trash from 'lucide/dist/esm/icons/trash.js';
import Trash2 from 'lucide/dist/esm/icons/trash-2.js';
import TriangleAlert from 'lucide/dist/esm/icons/triangle-alert.js';
import Upload from 'lucide/dist/esm/icons/upload.js';
import User from 'lucide/dist/esm/icons/user.js';
import UserCheck from 'lucide/dist/esm/icons/user-check.js';
import UserPlus from 'lucide/dist/esm/icons/user-plus.js';
import Users from 'lucide/dist/esm/icons/users.js';
import Wallet from 'lucide/dist/esm/icons/wallet.js';
import WifiOff from 'lucide/dist/esm/icons/wifi-off.js';
import Wrench from 'lucide/dist/esm/icons/wrench.js';
import X from 'lucide/dist/esm/icons/x.js';
import Zap from 'lucide/dist/esm/icons/zap.js';

const bundled = {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    ArrowRightLeft,
    BadgeCheck,
    Bell,
    BellOff,
    Calendar,
    CalendarClock,
    CalendarSync,
    ChartNoAxesColumn,
    ChartNoAxesCombined,
    Check,
    ChevronRight,
    ChevronsUpDown,
    CircleCheck,
    CircleCheckBig,
    CirclePercent,
    CircleX,
    Clock,
    ClockArrowDown,
    Construction,
    Copy,
    Download,
    Droplets,
    Edit,
    Eye,
    FileDown,
    FileText,
    FileUp,
    Filter,
    Flag,
    HardHat,
    Headset,
    House,
    Image,
    Info,
    Layers,
    LayoutDashboard,
    List,
    ListTodo,
    Lock,
    Map,
    MapPin,
    NotebookPen,
    OctagonAlert,
    Pause,
    Pencil,
    PieChart,
    Play,
    Plus,
    RefreshCw,
    Save,
    ScanLine,
    Search,
    Settings,
    ShieldCheck,
    SlidersHorizontal,
    Smartphone,
    SquareArrowOutUpRight,
    ThumbsUp,
    Trash,
    Trash2,
    TriangleAlert,
    Upload,
    User,
    UserCheck,
    UserPlus,
    Users,
    Wallet,
    WifiOff,
    Wrench,
    X,
    Zap,
};

let fullSet = null;

/** Lucide's lookup key for a data-lucide name ("circle-check" -> "CircleCheck"). */
const toPascalCase = (name) => name.replace(/(^|-)([a-z0-9])/g, (_, __, c) => c.toUpperCase());

/**
 * Replace every <i data-lucide="..."> under root with its SVG, as lucide's
 * createIcons() does. Elements that are already SVGs are left alone.
 *
 * @param {ParentNode} [root=document]
 * @returns {Promise<void>} Resolves once the icons are drawn.
 */
export async function renderIcons(root = document) {
    const pending = Array.from(root.querySelectorAll('[data-lucide]:not(svg)'));

    if (pending.length === 0) {
        return;
    }

    let icons = fullSet ?? bundled;

    if (!fullSet && pending.some((el) => !bundled[toPascalCase(el.getAttribute('data-lucide'))])) {
        fullSet = await import('lucide/dist/esm/iconsAndAliases.js');
        icons = fullSet;
    }

    pending.forEach((element) => replaceElement(element, { nameAttr: 'data-lucide', icons, attrs: {} }));
}

// TODO: None
