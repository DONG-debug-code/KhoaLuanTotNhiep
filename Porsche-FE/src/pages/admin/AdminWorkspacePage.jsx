import { useCallback, useEffect, useRef, useState } from "react";
import {
  Building2, CalendarClock, CalendarDays, FileText, LayoutDashboard, Package, ShoppingBag, Tag,
  UserRound, UserRoundCog, Users, CarFront, MessageSquareText, ShieldCheck,
} from "lucide-react";
import { deleteWorkspaceData, getWorkspaceData, postWorkspaceData } from "../../api/WorkspaceApi";
import AdminWorkspaceLayout from "../../components/workspaces/AdminWorkspaceLayout";
import OrderDetailModal from "../../components/workspaces/OrderDetailModal";
import { errorMessage } from "../chuyengia/workspace/expertUi";
import AdminRevenueDashboard from "./AdminRevenueDashboard";
import AdminChatView from "./AdminChatView";
import AdminKhoView from "./AdminKhoView";
import {
  AppointmentsView, BaysView, CustomersView, ExpertsView, InvoicesView, OrdersView,
  RosterView, StaffView, TestDrivesView, VehiclesView, AccountsView,
} from "./AdminViews";
import AdminPromotionsView from "./AdminPromotionsView";

const SOURCES = {
  dashboard: [],
  accounts: ["tai-khoan"],
  appointments: ["lich-hen", "chuyen-gia", "khu-vuc"],
  testDrives: ["lai-thu"],
  chat: [],
  vehicles: ["xe-khach-hang"],
  orders: ["don-hang"],
  invoices: ["hoa-don"],
  roster: ["lich-lam-viec"],
  bays: ["khu-vuc"],
  customers: ["khach-hang"],
  experts: ["chuyen-gia"],
  staff: ["nhan-vien"],
  products: [],
  promotions: ["khuyen-mai"],
};

const TITLES = {
  dashboard: "Dashboard", accounts: "Quản lý tài khoản", appointments: "Lịch hẹn", chat: "Chat khách hàng", testDrives: "Đăng ký lái thử", vehicles: "Xe khách hàng", orders: "Đơn hàng", invoices: "Hóa đơn",
  roster: "Lịch làm việc chuyên gia", bays: "Khu vực workshop", customers: "Khách hàng", promotions: "Mã khuyến mãi",
  experts: "Chuyên gia / tuner", staff: "Nhân viên", products: "Kho & sản phẩm",
};

const GROUPS = [
  { label: "Tổng quan", items: [{ key: "dashboard", label: TITLES.dashboard, icon: LayoutDashboard }] },
  {
    label: "Vận hành",
    items: [
      { key: "appointments", label: TITLES.appointments, icon: CalendarDays },
      { key: "chat", label: TITLES.chat, icon: MessageSquareText },
      { key: "testDrives", label: TITLES.testDrives, icon: CarFront },
      { key: "orders", label: TITLES.orders, icon: ShoppingBag },
      { key: "invoices", label: TITLES.invoices, icon: FileText },
      { key: "promotions", label: TITLES.promotions, icon: Tag },
      { key: "roster", label: TITLES.roster, icon: CalendarClock },
      { key: "bays", label: TITLES.bays, icon: Building2 },
    ],
  },
  {
    label: "Danh mục",
    items: [
      { key: "customers", label: TITLES.customers, icon: Users },
      { key: "vehicles", label: TITLES.vehicles, icon: CarFront },
      { key: "experts", label: TITLES.experts, icon: UserRound },
      { key: "staff", label: TITLES.staff, icon: UserRoundCog },
      { key: "accounts", label: TITLES.accounts, icon: ShieldCheck },
      { key: "products", label: TITLES.products, icon: Package },
    ],
  },
];

const KHO_ROLES = { inventory_manager: "Quản lý kho", parts_keeper: "Thủ kho phụ tùng" };
const MODULE_BY_KEY = {
  dashboard: "dashboard",
  accounts: "accounts",
  appointments: "appointments",
  testDrives: "test_drives",
  chat: "chat",
  vehicles: "customers",
  orders: "orders",
  invoices: "invoices",
  roster: "staff",
  bays: "appointments",
  customers: "customers",
  experts: "staff",
  staff: "staff",
  products: "inventory",
  promotions: "promotions",
};

const rowsOf = (value) => (Array.isArray(value) ? value : []);

export default function AdminWorkspacePage() {
  const [activeKey, setActiveKey] = useState("dashboard");
  const [data, setData] = useState({});
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [search, setSearch] = useState("");
  const [orderModalId, setOrderModalId] = useState(null);
  const [alertCount, setAlertCount] = useState(0);
  const [roleCode, setRoleCode] = useState(null);
  const [allowedModules, setAllowedModules] = useState([]);
  const [twoFactorSetupRequired, setTwoFactorSetupRequired] = useState(false);
  const [audit, setAudit] = useState({ logs: [], pagination: null });
  const [auditLoading, setAuditLoading] = useState(false);
  const [chatNotificationCount, setChatNotificationCount] = useState(0);
  const [chatNotice, setChatNotice] = useState("");
  const [chatNotificationError, setChatNotificationError] = useState("");
  const chatSnapshotRef = useRef(null);
  const chatPollInFlightRef = useRef(false);
  const visibleGroups = GROUPS
    .map((group) => ({ ...group, items: group.items.filter((item) => allowedModules.includes(MODULE_BY_KEY[item.key])) }))
    .filter((group) => group.items.length);
  const firstAllowedKey = GROUPS.flatMap((group) => group.items)
    .find((item) => allowedModules.includes(MODULE_BY_KEY[item.key]))?.key;

  const load = useCallback(async (key) => {
    setLoading(true);
    setError("");
    try {
      const sources = SOURCES[key];
      const results = await Promise.all(sources.map((source) => getWorkspaceData("admin", `workspace/${source}`)));
      setData(Object.fromEntries(sources.map((source, index) => [source, results[index]])));
    } catch (err) {
      setData({});
      setError(errorMessage(err, "Không thể tải dữ liệu quản trị."));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    getWorkspaceData("admin", "profile/data")
      .then((profile) => {
        if (!active) return;
        setRoleCode(profile?.vai_tro ?? "");
        const requiresSetup = Boolean(profile?.two_factor_required && !profile?.two_factor_enabled);
        setTwoFactorSetupRequired(requiresSetup);
        if (requiresSetup) {
          setAllowedModules([]);
          setActiveKey("");
          return;
        }
        const modules = Array.isArray(profile?.modules) ? profile.modules : [];
        setAllowedModules(modules);
        if (!modules.includes(MODULE_BY_KEY.dashboard)) {
          setActiveKey(GROUPS.flatMap((group) => group.items)
            .find((item) => modules.includes(MODULE_BY_KEY[item.key]))?.key || "");
        }
      })
      .catch(() => { if (active) { setRoleCode(""); setAllowedModules([]); } });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (roleCode === null || !activeKey || twoFactorSetupRequired) return undefined;
    let active = true;
    Promise.resolve().then(() => { if (active) void load(activeKey); });
    return () => { active = false; };
  }, [activeKey, load, roleCode, twoFactorSetupRequired]);

  const navigate = (key) => {
    if (!allowedModules.includes(MODULE_BY_KEY[key])) return;
    setActiveKey(key);
    setSearch("");
    setNotice("");
  };

  const run = async (path, payload, message) => {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await postWorkspaceData("admin", path, payload);
      setNotice(message);
      await load(activeKey);
      if (activeKey === "accounts") await loadAudit();
      return true;
    } catch (err) {
      setError(errorMessage(err, "Không thể thực hiện thao tác."));
      return false;
    } finally {
      setBusy(false);
    }
  };

  const remove = async (path, message) => {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await deleteWorkspaceData("admin", path);
      setNotice(message);
      await load(activeKey);
      return true;
    } catch (err) {
      setError(errorMessage(err, "Không thể thực hiện thao tác."));
      return false;
    } finally {
      setBusy(false);
    }
  };

  const loadAudit = useCallback(async (filters = {}) => {
    setAuditLoading(true);
    try {
      const result = await getWorkspaceData("admin", "tai-khoan/nhat-ky", filters);
      setAudit({
        logs: Array.isArray(result?.logs) ? result.logs : [],
        pagination: result?.pagination ?? null,
      });
    } catch (err) {
      setError(errorMessage(err, "Không thể tải nhật ký hoạt động."));
    } finally {
      setAuditLoading(false);
    }
  }, []);

  useEffect(() => {
    if (activeKey === "accounts" && allowedModules.includes("accounts")) void loadAudit();
  }, [activeKey, allowedModules, loadAudit]);

  useEffect(() => {
    if (!allowedModules.includes("chat")) {
      chatSnapshotRef.current = null;
      return undefined;
    }

    let active = true;
    const pollChatNotifications = async () => {
      if (document.hidden || chatPollInFlightRef.current) return;
      chatPollInFlightRef.current = true;
      try {
        const rows = await getWorkspaceData("admin", "workspace/chat");
        if (!active) return;

        const conversations = Array.isArray(rows) ? rows : [];
        const previous = chatSnapshotRef.current;
        const attention = conversations.filter((row) => row.trang_thai === "cho" || Number(row.so_chua_doc) > 0);
        if (previous) {
          const newActivity = attention.find((row) => {
            const old = previous.get(String(row.id));
            return !old
              ? row.trang_thai === "cho" || Number(row.so_chua_doc) > 0
              : Number(row.so_chua_doc) > old.unread;
          });
          if (newActivity) {
            const customerName = newActivity.ten_khach_hang || "Khách hàng";
            const message = newActivity.trang_thai === "cho"
              ? `${customerName} đang chờ nhân viên tiếp nhận chat.`
              : `Bạn có tin nhắn mới từ ${customerName}.`;
            setChatNotice(message);
          }
        }

        chatSnapshotRef.current = new Map(conversations.map((row) => [
          String(row.id),
          { unread: Number(row.so_chua_doc) || 0 },
        ]));
        setChatNotificationCount(attention.length);
        setChatNotificationError("");
      } catch (err) {
        if (active) setChatNotificationError(errorMessage(err, "Không thể kiểm tra thông báo chat."));
      } finally {
        chatPollInFlightRef.current = false;
      }
    };

    void pollChatNotifications();
    const timer = setInterval(() => { void pollChatNotifications(); }, 5000);
    const onVisibilityChange = () => {
      if (!document.hidden) void pollChatNotifications();
    };
    document.addEventListener("visibilitychange", onVisibilityChange);
    return () => {
      active = false;
      clearInterval(timer);
      document.removeEventListener("visibilitychange", onVisibilityChange);
    };
  }, [allowedModules]);

  useEffect(() => {
    if (!chatNotice) return undefined;
    const timer = setTimeout(() => setChatNotice(""), 10000);
    return () => clearTimeout(timer);
  }, [chatNotice]);

  const view = () => {
    if (activeKey === "dashboard") return <AdminRevenueDashboard onNavigate={navigate} onOpenOrder={setOrderModalId} onAlertCount={setAlertCount} />;
    if (activeKey === "appointments") {
      return <AppointmentsView rows={rowsOf(data["lich-hen"])} experts={rowsOf(data["chuyen-gia"])} bays={rowsOf(data["khu-vuc"])} search={search} run={run} busy={busy} />;
    }
    if (activeKey === "testDrives") return <TestDrivesView rows={rowsOf(data["lai-thu"])} search={search} run={run} busy={busy} />;
    if (activeKey === "accounts") return <AccountsView data={data["tai-khoan"]} search={search} run={run} busy={busy} audit={audit} auditLoading={auditLoading} loadAudit={loadAudit} />;
    if (activeKey === "promotions") return <AdminPromotionsView rows={rowsOf(data["khuyen-mai"])} run={run} remove={remove} busy={busy} />;
    if (activeKey === "chat") return <AdminChatView />;
    if (activeKey === "orders") return <OrdersView rows={rowsOf(data["don-hang"])} search={search} run={run} busy={busy} openOrder={setOrderModalId} />;
    if (activeKey === "invoices") return <InvoicesView rows={rowsOf(data["hoa-don"])} search={search} openOrder={setOrderModalId} />;
    if (activeKey === "roster") return <RosterView rows={rowsOf(data["lich-lam-viec"])} search={search} />;
    if (activeKey === "bays") return <BaysView rows={rowsOf(data["khu-vuc"])} search={search} />;
    if (activeKey === "customers") {
      const customerData = data["khach-hang"] || {};
      return (
        <CustomersView
          rows={rowsOf(customerData.khach_hang)}
          assignableStaff={rowsOf(customerData.assignable_staff)}
          search={search}
          run={run}
          busy={busy}
        />
      );
    }
    if (activeKey === "vehicles") return <VehiclesView rows={rowsOf(data["xe-khach-hang"])} search={search} />;
    if (activeKey === "experts") return <ExpertsView rows={rowsOf(data["chuyen-gia"])} search={search} />;
    if (activeKey === "staff") {
      const staffData = data["nhan-vien"] || {};
      return (
        <StaffView
          rows={rowsOf(staffData.nhan_vien)}
          roles={rowsOf(staffData.vai_tro_nhan_vien)}
          managers={rowsOf(staffData.quan_ly_truc_tiep)}
          search={search}
          run={run}
          busy={busy}
        />
      );
    }
    return <AdminKhoView search={search} />;
  };

  const hasData = Boolean(SOURCES[activeKey]?.every((source) => data[source] !== undefined));
  const groupsWithChatBadge = visibleGroups.map((group) => ({
    ...group,
    items: group.items.map((item) => item.key === "chat"
      ? { ...item, badge: allowedModules.includes("chat") ? chatNotificationCount || undefined : undefined }
      : item),
  }));
  const totalAlertCount = alertCount + (allowedModules.includes("chat") ? chatNotificationCount : 0);

  if (twoFactorSetupRequired) {
    return <AdminTwoFactorSetup />;
  }

  return (
    <AdminWorkspaceLayout
      groups={groupsWithChatBadge}
      roleLabel={KHO_ROLES[roleCode] ?? (roleCode === "super_admin" ? "Super Admin" : roleCode || "Nhân viên")}
      activeKey={activeKey}
      onNavigate={navigate}
      title={TITLES[activeKey]}
      search={search}
      onSearch={setSearch}
      alertCount={totalAlertCount}
      onAlertClick={() => {
        if (chatNotificationCount && allowedModules.includes("chat")) {
          navigate("chat");
          setChatNotice("");
          return;
        }
        navigate(alertCount && allowedModules.includes("appointments") ? "appointments" : firstAllowedKey || "dashboard");
      }}
    >
      {chatNotificationError ? <p role="alert" className="mb-4 rounded-lg border border-[#F6C9C9] bg-[#FDE8E8] px-3 py-2 text-xs text-[#AC0021]">{chatNotificationError}</p> : null}
      {chatNotice ? (
        <button
          type="button"
          role="status"
          onClick={() => { navigate("chat"); setChatNotice(""); }}
          className="fixed right-5 top-20 z-[80] max-w-sm rounded-xl border border-[#E8DCC4] bg-white px-4 py-3 text-left text-sm font-semibold text-[#17171A] shadow-lg"
        >
          {chatNotice} <span className="ml-1 text-[#AC0021]">Mở chat →</span>
        </button>
      ) : null}
      {activeKey !== "dashboard" ? <h1 className="mb-6 text-3xl font-extrabold tracking-tight">{TITLES[activeKey]}</h1> : null}
      {error ? <p role="alert" className="mb-5 rounded-xl border border-[#F6C9C9] bg-[#FDE8E8] px-4 py-3 text-sm text-[#AC0021]">{error}</p> : null}
      {notice ? <p role="status" className="mb-5 rounded-xl border border-[#BFE5CD] bg-[#E4F5EA] px-4 py-3 text-sm text-[#1F7A3D]">{notice}</p> : null}
      {roleCode === null || (loading && !hasData) ? <p className="py-16 text-center text-sm text-[#63635E]">Đang tải dữ liệu...</p> : null}
      {roleCode !== null && hasData && activeKey ? view() : null}
      {roleCode !== null && !firstAllowedKey ? <p className="py-16 text-center text-sm text-[#63635E]">Vai trò của bạn chưa được cấp quyền vào module quản trị.</p> : null}
      {orderModalId ? <OrderDetailModal orderId={orderModalId} role="admin" onClose={() => setOrderModalId(null)} /> : null}
    </AdminWorkspaceLayout>
  );
}

function AdminTwoFactorSetup() {
  const [setup, setSetup] = useState(null);
  const [code, setCode] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    postWorkspaceData("admin", "profile/2fa/setup", {})
      .then((result) => { if (active) setSetup(result?.data ?? null); })
      .catch((err) => { if (active) setError(errorMessage(err, "Không thể tạo cấu hình xác thực hai bước.")); });
    return () => { active = false; };
  }, []);

  const enable = async (event) => {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await postWorkspaceData("admin", "profile/2fa/enable", { code });
      window.location.reload();
    } catch (err) {
      setError(errorMessage(err, "Không thể bật xác thực hai bước."));
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className="flex min-h-screen items-center justify-center bg-[#F5F5F2] p-5">
      <section className="w-full max-w-xl space-y-5 rounded-2xl border border-[#E8E8E4] bg-white p-7 shadow-sm">
        <div>
          <p className="text-xs font-bold uppercase tracking-[0.16em] text-[#AC0021]">Bảo mật tài khoản</p>
          <h1 className="mt-2 text-2xl font-extrabold">Bật xác thực hai bước</h1>
          <p className="mt-2 text-sm text-[#63635E]">Vai trò của bạn yêu cầu mã TOTP. Dùng ứng dụng xác thực để quét URI hoặc nhập khóa bí mật.</p>
        </div>
        {error ? <p role="alert" className="rounded-lg bg-[#FDE8E8] p-3 text-sm text-[#AC0021]">{error}</p> : null}
        {setup ? (
          <>
            <label className="block text-xs font-semibold">Khóa bí mật
              <input readOnly value={setup.secret} className="mt-1 w-full rounded-lg border border-[#E4E4E0] bg-[#FAFAF8] px-3 py-2 font-mono text-sm" />
            </label>
            <label className="block text-xs font-semibold">URI cấu hình ứng dụng
              <textarea readOnly value={setup.otpauth_uri} rows={2} className="mt-1 w-full resize-none rounded-lg border border-[#E4E4E0] bg-[#FAFAF8] px-3 py-2 text-xs" />
            </label>
            <form onSubmit={enable} className="space-y-3">
              <label className="block text-xs font-semibold">Mã 6 chữ số
                <input required inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} value={code} onChange={(event) => setCode(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2 font-mono tracking-[0.3em]" />
              </label>
              <button type="submit" disabled={busy || code.length !== 6} className="w-full rounded-lg bg-[#AC0021] px-4 py-3 text-sm font-bold text-white disabled:opacity-50">{busy ? "Đang xác minh..." : "Xác minh và bật 2FA"}</button>
            </form>
          </>
        ) : !error ? <p className="text-sm text-[#63635E]">Đang tạo cấu hình...</p> : null}
      </section>
    </main>
  );
}
