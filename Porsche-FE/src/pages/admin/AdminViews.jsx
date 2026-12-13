import { useEffect, useState } from "react";
import AdminDataTable, { ActionButton, Chip, StatCards } from "./AdminDataTable";
import VehicleHistoryModal from "../../components/workspaces/VehicleHistoryModal";
import { getWorkspaceData } from "../../api/WorkspaceApi";
import { formatDate, formatMoney } from "../chuyengia/workspace/expertUi";

const APPOINTMENT_STATUS = {
  0: { label: "Chờ xác nhận", tone: "gold" },
  1: { label: "Đã xác nhận", tone: "gray" },
  2: { label: "Hoàn thành", tone: "dark" },
  3: { label: "Đã hủy", tone: "red" },
};

const ORDER_STATUS = {
  cho_xac_nhan: { label: "Chờ xác nhận", tone: "gold" },
  da_xac_nhan: { label: "Đã xác nhận", tone: "gray" },
  dang_giao: { label: "Đang xử lý", tone: "gray" },
  hoan_thanh: { label: "Hoàn thành", tone: "dark" },
  yeu_cau_huy: { label: "Yêu cầu hủy", tone: "red" },
  da_huy_hoan_kho: { label: "Đã hủy", tone: "red" },
};

const NEXT_ORDER_STEP = {
  cho_xac_nhan: { to: "da_xac_nhan", label: "Xác nhận" },
  da_xac_nhan: { to: "dang_giao", label: "Bắt đầu xử lý" },
  dang_giao: { to: "hoan_thanh", label: "Hoàn thành" },
};

const dateTime = (value) => (value ? new Date(value.replace(" ", "T") + "Z").toLocaleString("vi-VN", { timeZone: "Asia/Ho_Chi_Minh" }) : "—");

function Person({ name, sub }) {
  return <div><p className="font-semibold">{name || "—"}</p>{sub ? <p className="text-xs text-[#63635E]">{sub}</p> : null}</div>;
}

function AssignModal({ appointment, experts, bays, onClose, onSubmit }) {
  const [expertId, setExpertId] = useState(appointment.id_chuyen_gia || "");
  const [bayId, setBayId] = useState(appointment.id_khu_vuc_workshop || "");
  const [reason, setReason] = useState("");
  const changingExpert = Boolean(appointment.id_chuyen_gia) && Number(expertId) !== Number(appointment.id_chuyen_gia);
  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <form onClick={(event) => event.stopPropagation()} onSubmit={(event) => { event.preventDefault(); onSubmit({ id: appointment.id, id_chuyen_gia: Number(expertId), id_khu_vuc_workshop: Number(bayId), ...(changingExpert && reason.trim() ? { ly_do: reason.trim() } : {}) }); }} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6">
        <h3 className="text-lg font-extrabold">Phân công {appointment.ma_dat_lich}</h3>
        <label className="block text-sm font-medium">Chuyên gia
          <select required value={expertId} onChange={(event) => setExpertId(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5">
            <option value="">Chọn chuyên gia</option>
            {experts.filter((item) => item.trang_thai === 1).map((item) => <option key={item.id} value={item.id}>{item.ho_ten}</option>)}
          </select>
        </label>
        <label className="block text-sm font-medium">Khu vực workshop
          <select required value={bayId} onChange={(event) => setBayId(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5">
            <option value="">Chọn khu vực</option>
            {bays.filter((item) => Number(item.trang_thai) === 1).map((item) => <option key={item.id} value={item.id}>{item.ten_khu_vuc}</option>)}
          </select>
        </label>
        {changingExpert ? (
          <label className="block text-sm font-medium">Lý do đổi chuyên gia (gửi cho khách)
            <input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={500} placeholder="Ví dụ: Chuyên gia không có mặt vào giờ hẹn" className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
        ) : null}
        <div className="flex justify-end gap-2"><ActionButton onClick={onClose}>Đóng</ActionButton><button type="submit" className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white">Lưu phân công</button></div>
      </form>
    </div>
  );
}

function RescheduleModal({ appointment, experts, onClose, onSubmit }) {
  const [date, setDate] = useState(String(appointment.ngay_dat).slice(0, 10));
  const [time, setTime] = useState(String(appointment.gio_dat).slice(0, 5));
  const [expertId, setExpertId] = useState(appointment.id_chuyen_gia || "");
  const [reason, setReason] = useState("");
  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <form onClick={(event) => event.stopPropagation()} onSubmit={(event) => { event.preventDefault(); onSubmit({ id: appointment.id, ngay_dat: date, gio_dat: time, ...(expertId ? { id_chuyen_gia: Number(expertId) } : {}), ...(reason.trim() ? { ly_do: reason.trim() } : {}) }); }} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6">
        <h3 className="text-lg font-extrabold">Đổi lịch {appointment.ma_dat_lich}</h3>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-sm font-medium">Ngày mới
            <input required type="date" value={date} onChange={(event) => setDate(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
          <label className="block text-sm font-medium">Giờ mới
            <input required type="time" value={time} onChange={(event) => setTime(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
        </div>
        <label className="block text-sm font-medium">Chuyên gia phụ trách
          <select value={expertId} onChange={(event) => setExpertId(event.target.value)} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5">
            <option value="">Giữ nguyên</option>
            {experts.filter((item) => item.trang_thai === 1).map((item) => <option key={item.id} value={item.id}>{item.ho_ten}</option>)}
          </select>
        </label>
        <label className="block text-sm font-medium">Lý do (gửi cho khách)
          <input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={500} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
        </label>
        <p className="text-xs text-[#63635E]">Hệ thống kiểm tra chuyên gia và khu vực còn trống, sau đó thông báo cho khách qua chat, email và lịch hẹn của khách.</p>
        <div className="flex justify-end gap-2"><ActionButton onClick={onClose}>Đóng</ActionButton><button type="submit" className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white">Đổi lịch và thông báo</button></div>
      </form>
    </div>
  );
}

export function AppointmentsView({ rows, experts, bays, search, run, busy }) {
  const [assigning, setAssigning] = useState(null);
  const [rescheduling, setRescheduling] = useState(null);
  const count = (status) => rows.filter((row) => Number(row.trang_thai) === status).length;
  const tabs = [
    { key: "all", label: "Tất cả" },
    ...[0, 1, 2, 3].map((status) => ({ key: String(status), label: APPOINTMENT_STATUS[status].label, test: (row) => Number(row.trang_thai) === status })),
  ];

  return (
    <div className="space-y-6">
      <StatCards items={[
        { label: "Chờ xác nhận", value: count(0), dot: "#B8862B" },
        { label: "Đã xác nhận", value: count(1) },
        { label: "Hoàn thành", value: count(2) },
        { label: "Đã hủy", value: count(3), dot: "#8B8B86" },
      ]} />
      <AdminDataTable
        rows={rows}
        search={search}
        tabs={tabs}
        searchText={(row) => `${row.ma_dat_lich} ${row.ten_khach_hang} ${row.dien_thoai} ${row.bien_so_xe} ${row.thong_tin_xe} ${row.ten_chuyen_gia}`}
        emptyMessage="Chưa có lịch hẹn nào."
        columns={[
          { label: "Mã lịch", render: (row) => <Person name={<span className="font-mono">{row.ma_dat_lich}</span>} sub={`Tạo ${formatDate(row.ngay_tao)}`} /> },
          { label: "Khách hàng", render: (row) => <Person name={row.ten_khach_hang} sub={row.dien_thoai} /> },
          { label: "Dịch vụ", render: (row) => <Person name={row.dich_vu} sub={row.thong_tin_xe || row.id_don_hang && `Đơn DH-${String(row.id_don_hang).padStart(6, "0")}`} /> },
          { label: "Chuyên gia", render: (row) => <Person name={row.ten_chuyen_gia || "Chưa phân công"} sub={row.ten_khu_vuc} /> },
          { label: "Thời gian", render: (row) => <Person name={formatDate(row.ngay_dat)} sub={row.gio_dat} /> },
          { label: "Trạng thái", render: (row) => { const meta = APPOINTMENT_STATUS[Number(row.trang_thai)]; return <Chip tone={meta.tone}>{meta.label}</Chip>; } },
          { label: "Giá trị", align: "right", render: (row) => (row.gia_tri ? formatMoney(row.gia_tri) : "—") },
        ]}
        actions={(row) => {
          const status = Number(row.trang_thai);
          if (status > 1) return null;
          return (
            <>
              {status === 0 ? <ActionButton tone="primary" disabled={busy} onClick={() => run("lich-hen/xac-nhan", { id: row.id }, "Đã xác nhận lịch hẹn.")}>Xác nhận</ActionButton> : null}
              <ActionButton disabled={busy} onClick={() => setRescheduling(row)}>Đổi lịch</ActionButton>
              <ActionButton disabled={busy} onClick={() => setAssigning(row)}>{row.id_chuyen_gia ? "Đổi chuyên gia" : "Phân công"}</ActionButton>
              <ActionButton tone="danger" disabled={busy} onClick={() => window.confirm(`Hủy lịch ${row.ma_dat_lich}? Khách hàng sẽ nhận email thông báo.`) && run("lich-hen/huy", { id: row.id }, "Đã hủy lịch hẹn.")}>Hủy</ActionButton>
            </>
          );
        }}
      />
      {assigning ? <AssignModal appointment={assigning} experts={experts} bays={bays} onClose={() => setAssigning(null)} onSubmit={async (payload) => { if (await run("lich-hen/phan-cong", payload, "Đã phân công lịch hẹn.")) setAssigning(null); }} /> : null}
      {rescheduling ? <RescheduleModal appointment={rescheduling} experts={experts} onClose={() => setRescheduling(null)} onSubmit={async (payload) => { if (await run("lich-hen/doi-lich", payload, "Đã đổi lịch và thông báo cho khách hàng.")) setRescheduling(null); }} /> : null}
    </div>
  );
}

const TEST_DRIVE_STATUS = {
  0: { label: "Mới đăng ký", tone: "gold" },
  1: { label: "Đã xác nhận", tone: "gray" },
  2: { label: "Đã lái thử", tone: "dark" },
  3: { label: "Đã hủy", tone: "red" },
};

function TestDriveModal({ registration, onClose, onSubmit }) {
  const [form, setForm] = useState({
    ngay_hen: String(registration.ngay_hen).slice(0, 10),
    gio_hen: registration.gio_hen,
    dia_diem: registration.dia_diem,
    ghi_chu_nhan_vien: registration.ghi_chu_nhan_vien || "",
  });
  const set = (key) => (event) => setForm((current) => ({ ...current, [key]: event.target.value }));
  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <form onClick={(event) => event.stopPropagation()} onSubmit={(event) => { event.preventDefault(); onSubmit({ id: registration.id, ...form, trang_thai: 1 }); }} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6">
        <h3 className="text-lg font-extrabold">Đổi lịch lái thử {registration.ma_lai_thu}</h3>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-sm font-medium">Ngày
            <input required type="date" value={form.ngay_hen} onChange={set("ngay_hen")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
          <label className="block text-sm font-medium">Giờ
            <input required type="time" value={form.gio_hen} onChange={set("gio_hen")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
        </div>
        <label className="block text-sm font-medium">Địa điểm
          <input required value={form.dia_diem} onChange={set("dia_diem")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
        </label>
        <label className="block text-sm font-medium">Ghi chú gửi khách
          <textarea rows={3} value={form.ghi_chu_nhan_vien} onChange={set("ghi_chu_nhan_vien")} className="mt-1 w-full resize-none rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
        </label>
        <p className="text-xs text-[#63635E]">Khách hàng sẽ nhận email thông báo lịch mới và có thể trả lời trực tiếp email đó.</p>
        <div className="flex justify-end gap-2"><ActionButton onClick={onClose}>Đóng</ActionButton><button type="submit" className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white">Lưu và gửi email</button></div>
      </form>
    </div>
  );
}

export function TestDrivesView({ rows, search, run, busy }) {
  const [editing, setEditing] = useState(null);
  const count = (status) => rows.filter((row) => Number(row.trang_thai) === status).length;
  const tabs = [
    { key: "all", label: "Tất cả" },
    ...[0, 1, 2, 3].map((status) => ({ key: String(status), label: TEST_DRIVE_STATUS[status].label, test: (row) => Number(row.trang_thai) === status })),
  ];

  return (
    <div className="space-y-6">
      <StatCards items={[
        { label: "Mới đăng ký", value: count(0), dot: "#B8862B" },
        { label: "Đã xác nhận", value: count(1) },
        { label: "Đã lái thử", value: count(2) },
        { label: "Đã hủy", value: count(3), dot: "#8B8B86" },
      ]} />
      <AdminDataTable
        rows={rows}
        search={search}
        tabs={tabs}
        searchText={(row) => `${row.ma_lai_thu} ${row.ho_ten} ${row.email} ${row.so_dien_thoai} ${row.dong_xe}`}
        emptyMessage="Chưa có đăng ký lái thử nào."
        columns={[
          { label: "Mã", render: (row) => <Person name={<span className="font-mono">{row.ma_lai_thu}</span>} sub={dateTime(row.created_at)} /> },
          { label: "Khách hàng", render: (row) => <Person name={row.ho_ten} sub={`${row.so_dien_thoai} · ${row.email}`} /> },
          { label: "Dòng xe", render: (row) => <Person name={row.dong_xe || "—"} sub={row.ghi_chu} /> },
          { label: "Lịch hẹn", render: (row) => <Person name={`${formatDate(row.ngay_hen)} ${row.gio_hen}`} sub={row.dia_diem} /> },
          { label: "Trạng thái", render: (row) => { const meta = TEST_DRIVE_STATUS[Number(row.trang_thai)]; return <Chip tone={meta.tone}>{meta.label}</Chip>; } },
        ]}
        actions={(row) => {
          const status = Number(row.trang_thai);
          if (status > 1) return null;
          return (
            <>
              <ActionButton disabled={busy} onClick={() => setEditing(row)}>Đổi lịch</ActionButton>
              <ActionButton tone="primary" disabled={busy} onClick={() => run("lai-thu/cap-nhat", { id: row.id, trang_thai: 2 }, "Đã ghi nhận khách đã lái thử.")}>Hoàn tất</ActionButton>
              <ActionButton tone="danger" disabled={busy} onClick={() => window.confirm(`Hủy lịch lái thử ${row.ma_lai_thu}? Khách hàng sẽ nhận email thông báo.`) && run("lai-thu/cap-nhat", { id: row.id, trang_thai: 3 }, "Đã hủy lịch lái thử.")}>Hủy</ActionButton>
            </>
          );
        }}
      />
      {editing ? <TestDriveModal registration={editing} onClose={() => setEditing(null)} onSubmit={async (payload) => { if (await run("lai-thu/cap-nhat", payload, "Đã cập nhật lịch lái thử và gửi email cho khách.")) setEditing(null); }} /> : null}
    </div>
  );
}

export function VehiclesView({ rows, search }) {
  const [selected, setSelected] = useState(null);
  return (
    <div className="space-y-6">
      <AdminDataTable
        rows={rows}
        search={search}
        searchText={(row) => `${row.ten_xe} ${row.bien_so_xe} ${row.chu_xe} ${row.so_dien_thoai} ${row.dong_xe}`}
        emptyMessage="Chưa có xe nào trong garage của khách hàng."
        columns={[
          { label: "Xe", render: (row) => <Person name={row.ten_xe} sub={<span className="font-mono">{row.bien_so_xe}</span>} /> },
          { label: "Chủ xe", render: (row) => <Person name={row.chu_xe} sub={row.so_dien_thoai} /> },
          { label: "Thông tin", render: (row) => <Person name={[row.dong_xe, row.nam_san_xuat, row.mau_sac].filter(Boolean).join(" · ") || "—"} sub={row.so_km != null ? `${Number(row.so_km).toLocaleString("vi-VN")} km` : null} /> },
          { label: "Lịch sử", render: (row) => <Person name={`${row.so_ban_ghi} bản ghi`} sub={row.lan_cuoi ? `Gần nhất ${formatDate(row.lan_cuoi)}` : "Chưa có"} /> },
        ]}
        actions={(row) => <ActionButton tone="primary" onClick={() => setSelected(row)}>Lịch sử / Ghi nhận</ActionButton>}
      />
      {selected ? <VehicleHistoryModal vehicle={selected} staff onClose={() => setSelected(null)} /> : null}
    </div>
  );
}

const ACCOUNT_TYPE = {
  nhan_vien: { label: "Nhân viên", tone: "dark" },
  chuyen_gia: { label: "Chuyên gia", tone: "gold" },
  khach_hang: { label: "Khách hàng", tone: "gray" },
};

export function AccountsView({ data, search, run, busy, audit = {}, auditLoading = false, loadAudit }) {
  const rows = Array.isArray(data?.tai_khoan) ? data.tai_khoan : [];
  const roles = Array.isArray(data?.vai_tro_nhan_vien) ? data.vai_tro_nhan_vien : [];
  const auditRows = Array.isArray(audit.logs) ? audit.logs : [];
  const auditPagination = audit.pagination;
  const count = (test) => rows.filter(test).length;
  const accountStatus = (row) => row.account_status || (Number(row.trang_thai) === 1 ? "active" : "locked");
  const [pendingAction, setPendingAction] = useState(null);
  const [reason, setReason] = useState("");
  const [auditFilters, setAuditFilters] = useState({ actor_id: "", action: "", from: "", to: "" });
  const auditActions = [
    ["login_succeeded", "Đăng nhập thành công"], ["login_failed", "Đăng nhập thất bại"],
    ["account_created", "Tạo tài khoản"], ["doi_vai_tro", "Đổi vai trò"],
    ["tai_khoan_da_xoa", "Xóa tài khoản nhân viên"],
    ["khoa", "Khóa tài khoản"], ["mo_khoa", "Mở khóa tài khoản"],
    ["dang_xuat_tat_ca_phien", "Đăng xuất tất cả phiên"],
    ["activation_link_resent", "Gửi lại link kích hoạt"],
    ["password_reset_requested", "Yêu cầu đặt lại mật khẩu"],
    ["password_reset_completed", "Hoàn tất đặt lại mật khẩu"],
    ["employee_activated", "Kích hoạt nhân viên"], ["export_customers", "Xuất dữ liệu"],
  ];
  const moduleLabels = {
    dashboard: "Tổng quan", customers: "Khách hàng", orders: "Đơn hàng", invoices: "Hóa đơn",
    inventory: "Kho", appointments: "Lịch hẹn", test_drives: "Lái thử", chat: "Chat",
    staff: "Nhân viên", accounts: "Tài khoản",
  };
  const abilityLabels = {
    view: "xem", view_team: "xem theo nhóm", view_own: "xem của mình", view_branch: "xem chi nhánh",
    manage: "quản lý", manage_own: "quản lý của mình", manage_team: "quản lý nhóm",
    assign: "phân lead", approve_quotes: "duyệt báo giá", create: "tạo", update_stock: "cập nhật tồn",
  };
  const submitAuditFilters = (event) => {
    event.preventDefault();
    void loadAudit?.({ ...auditFilters, page: 1 });
  };
  const auditValue = (value) => {
    if (!value) return "—";
    try {
      return JSON.stringify(typeof value === "string" ? JSON.parse(value) : value);
    } catch {
      return String(value);
    }
  };
  const tabs = [
    { key: "all", label: "Tất cả" },
    { key: "nv", label: "Nhân viên", test: (row) => row.loai === "nhan_vien" },
    { key: "cg", label: "Chuyên gia", test: (row) => row.loai === "chuyen_gia" },
    { key: "kh", label: "Khách hàng", test: (row) => row.loai === "khach_hang" },
    { key: "khoa", label: "Bị khóa", test: (row) => accountStatus(row) === "locked" },
  ];

  const toggleLock = (row) => {
    const status = accountStatus(row);
    if (status === "pending") return;
    setReason("");
    setPendingAction({ type: status === "active" ? "lock" : "unlock", row });
  };

  const changeRole = (row, roleId) => {
    if (!roleId || Number(roleId) === Number(row.vai_tro_id)) return;
    setReason("");
    setPendingAction({ type: "role", row, roleId: Number(roleId) });
  };

  const archiveStaff = (row) => {
    setReason("");
    setPendingAction({ type: "archive", row });
  };

  const confirmAction = async (event) => {
    event.preventDefault();
    if (!pendingAction || reason.trim().length < 3) return;
    const { type, row, roleId } = pendingAction;
    const payload = type === "role"
      ? { id: row.id, vai_tro_id: roleId, ly_do: reason.trim() }
      : type === "archive"
        ? { id: row.id, ly_do: reason.trim() }
        : { loai: row.loai, id: row.id, khoa: type === "lock", ly_do: reason.trim() };
    const path = type === "role"
      ? "tai-khoan/doi-vai-tro"
      : type === "archive" ? "tai-khoan/xoa-nhan-vien" : "tai-khoan/trang-thai";
    const message = type === "role"
      ? `Đã đổi vai trò của ${row.ho_ten}.`
      : type === "archive" ? `Đã xóa tài khoản ${row.email}; hồ sơ và lịch sử được giữ lại.`
      : type === "lock" ? `Đã khóa tài khoản ${row.email}.` : `Đã mở khóa tài khoản ${row.email}.`;
    if (await run(path, payload, message)) setPendingAction(null);
  };

  return (
    <div className="space-y-6">
      <StatCards items={[
        { label: "Nhân viên", value: count((row) => row.loai === "nhan_vien") },
        { label: "Chuyên gia", value: count((row) => row.loai === "chuyen_gia") },
        { label: "Khách hàng", value: count((row) => row.loai === "khach_hang") },
        { label: "Bị khóa / chưa kích hoạt", value: count((row) => Number(row.trang_thai) !== 1), dot: "#8B8B86" },
      ]} />
      <details className="rounded-xl border border-[#E8E8E4] bg-white px-4 py-3">
        <summary className="cursor-pointer text-sm font-bold">Ma trận quyền theo vai trò</summary>
        <div className="mt-3 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
          {roles.map((role) => (
            <div key={role.id} className="rounded-lg bg-[#F7F7F5] p-3">
              <p className="text-xs font-bold">{role.ten}</p>
              <div className="mt-2 space-y-1">
                {Object.entries(role.permissions || {}).map(([module, abilities]) => (
                  <p key={module} className="text-[11px] text-[#555550]">
                    <span className="font-semibold">{moduleLabels[module] || module}:</span> {(abilities || []).map((ability) => abilityLabels[ability] || ability).join(", ")}
                  </p>
                ))}
                {!Object.keys(role.permissions || {}).length ? <p className="text-[11px] text-[#777]">Chưa có module được cấp quyền.</p> : null}
              </div>
            </div>
          ))}
        </div>
      </details>
      <AdminDataTable
        rows={rows}
        search={search}
        tabs={tabs}
        searchText={(row) => `${row.ho_ten} ${row.email} ${row.so_dien_thoai} ${row.vai_tro}`}
        emptyMessage="Không có tài khoản nào."
        columns={[
          { label: "Tài khoản", render: (row) => <Person name={row.ho_ten} sub={row.email} /> },
          { label: "Loại", render: (row) => <Chip tone={ACCOUNT_TYPE[row.loai].tone}>{ACCOUNT_TYPE[row.loai].label}</Chip> },
          {
            label: "Vai trò",
            render: (row) => (row.loai === "nhan_vien" ? (
              <select aria-label={`Vai trò của ${row.ho_ten}`} value={row.vai_tro_id ?? ""} disabled={busy} onChange={(event) => changeRole(row, event.target.value)} className="rounded-lg border border-[#E4E4E0] bg-white px-2 py-1.5 text-xs">
                {roles.map((role) => <option key={role.id} value={role.id}>{role.ten}</option>)}
              </select>
            ) : row.vai_tro),
          },
          { label: "Phiên đăng nhập", render: (row) => <Person name={`${row.so_phien} phiên`} sub={row.dang_nhap_gan_nhat ? `Gần nhất ${dateTime(row.dang_nhap_gan_nhat)}` : "Chưa đăng nhập"} /> },
          { label: "Trạng thái", render: (row) => {
            const meta = { active: ["Hoạt động", "dark"], pending: ["Chưa kích hoạt", "gold"], locked: ["Bị khóa", "red"] }[accountStatus(row)] || ["Không xác định", "gray"];
            return <Chip tone={meta[1]}>{meta[0]}</Chip>;
          } },
        ]}
        actions={(row) => (
          <div className="flex flex-wrap gap-1">
            {row.loai === "nhan_vien" && accountStatus(row) === "pending" ? (
              <ActionButton disabled={busy} onClick={() => run("nhan-vien/activation/resend", { id: row.id }, `Đã gửi lại liên kết kích hoạt cho ${row.email}.`)}>Gửi lại link</ActionButton>
            ) : null}
            {row.loai === "nhan_vien" ? (
              <ActionButton tone="danger" disabled={busy} onClick={() => archiveStaff(row)}>Xóa tài khoản</ActionButton>
            ) : null}
            <ActionButton disabled={busy} onClick={() => run("tai-khoan/dang-xuat-phien", { loai: row.loai, id: row.id }, `Đã đăng xuất tất cả phiên của ${row.email}.`)}>Đăng xuất phiên</ActionButton>
            {accountStatus(row) !== "pending" ? (
              <ActionButton tone={accountStatus(row) === "active" ? "danger" : "primary"} disabled={busy} onClick={() => toggleLock(row)}>
                {accountStatus(row) === "active" ? "Khóa" : "Mở khóa"}
              </ActionButton>
            ) : null}
          </div>
        )}
      />
      {pendingAction ? (
        <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={() => setPendingAction(null)}>
          <form onSubmit={confirmAction} onClick={(event) => event.stopPropagation()} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6">
            <div>
              <h3 className="text-lg font-extrabold">
                {pendingAction.type === "role" ? "Xác nhận đổi vai trò" : pendingAction.type === "lock" ? "Xác nhận khóa tài khoản" : pendingAction.type === "archive" ? "Xác nhận xóa tài khoản" : "Xác nhận mở khóa tài khoản"}
              </h3>
              <p className="mt-1 text-sm text-[#63635E]">{pendingAction.row.ho_ten} · {pendingAction.row.email}</p>
            </div>
            {pendingAction.type === "role" ? (
              <p className="text-sm">Vai trò mới: <strong>{roles.find((role) => role.id === pendingAction.roleId)?.ten || "—"}</strong>. Toàn bộ phiên hiện tại sẽ bị thu hồi.</p>
            ) : pendingAction.type === "lock" ? (
              <p className="text-sm">Tài khoản sẽ bị khóa và toàn bộ phiên đăng nhập sẽ bị thu hồi.</p>
            ) : pendingAction.type === "archive" ? (
              <p className="text-sm">Tài khoản sẽ bị vô hiệu hóa và ẩn khỏi danh sách quản lý. Lịch sử, đơn hàng và dữ liệu liên quan vẫn được giữ lại.</p>
            ) : null}
            <label className="block text-sm font-medium">Lý do bắt buộc
              <textarea required minLength={3} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} rows={3} className="mt-1 w-full resize-none rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
            </label>
            <div className="flex justify-end gap-2">
              <ActionButton onClick={() => setPendingAction(null)}>Hủy</ActionButton>
              <button type="submit" disabled={busy || reason.trim().length < 3} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                {busy ? "Đang xử lý..." : pendingAction.type === "archive" ? "Xóa tài khoản" : "Xác nhận"}
              </button>
            </div>
          </form>
        </div>
      ) : null}
      <section className="space-y-4 rounded-2xl border border-[#E8E8E4] bg-white p-5">
        <div>
          <h2 className="text-lg font-bold">Nhật ký hoạt động</h2>
          <p className="text-xs text-[#63635E]">Nhật ký chỉ đọc, có lưu người thực hiện, lý do và thông tin truy cập.</p>
        </div>
        <form onSubmit={submitAuditFilters} className="grid gap-3 md:grid-cols-5">
          <label className="text-xs font-medium">Người thực hiện
            <select value={auditFilters.actor_id} onChange={(event) => setAuditFilters((current) => ({ ...current, actor_id: event.target.value }))} className="mt-1 w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2">
              <option value="">Tất cả</option>
              {rows.filter((row) => row.loai === "nhan_vien").map((row) => <option key={row.id} value={row.id}>{row.ho_ten}</option>)}
            </select>
          </label>
          <label className="text-xs font-medium">Hành động
            <select value={auditFilters.action} onChange={(event) => setAuditFilters((current) => ({ ...current, action: event.target.value }))} className="mt-1 w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2">
              <option value="">Tất cả</option>
              {auditActions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <label className="text-xs font-medium">Từ ngày
            <input type="date" value={auditFilters.from} onChange={(event) => setAuditFilters((current) => ({ ...current, from: event.target.value }))} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2" />
          </label>
          <label className="text-xs font-medium">Đến ngày
            <input type="date" value={auditFilters.to} onChange={(event) => setAuditFilters((current) => ({ ...current, to: event.target.value }))} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2" />
          </label>
          <button type="submit" disabled={auditLoading} className="self-end rounded-lg bg-[#151515] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
            {auditLoading ? "Đang lọc..." : "Lọc nhật ký"}
          </button>
        </form>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[900px] text-left text-xs">
            <thead className="border-b border-[#E8E8E4] text-[#63635E]">
              <tr>{["Thời gian", "Người thực hiện", "Hành động", "Đối tượng", "Thay đổi", "Lý do / IP"].map((label) => <th key={label} className="px-3 py-2 font-semibold">{label}</th>)}</tr>
            </thead>
            <tbody>
              {auditRows.map((entry) => (
                <tr key={entry.id} className="border-b border-[#F0F0ED] align-top">
                  <td className="whitespace-nowrap px-3 py-3">{dateTime(entry.created_at)}</td>
                  <td className="px-3 py-3">{entry.actor_name || (entry.actor_id ? `#${entry.actor_id}` : "Hệ thống / khách hàng")}</td>
                  <td className="px-3 py-3 font-semibold">{auditActions.find(([value]) => value === entry.action)?.[1] || entry.action}</td>
                  <td className="px-3 py-3">{entry.target_type || "—"} {entry.target_id ? `#${entry.target_id}` : ""}</td>
                  <td className="max-w-[280px] whitespace-normal px-3 py-3">
                    <div><span className="text-[#777]">Cũ:</span> {auditValue(entry.old_value)}</div>
                    <div><span className="text-[#777]">Mới:</span> {auditValue(entry.new_value)}</div>
                  </td>
                  <td className="max-w-[240px] whitespace-normal px-3 py-3">{entry.reason || "—"}<div className="mt-1 text-[#777]">{entry.ip || "—"}</div></td>
                </tr>
              ))}
              {!auditLoading && !auditRows.length ? <tr><td colSpan={6} className="px-3 py-8 text-center text-[#777]">Không có nhật ký phù hợp.</td></tr> : null}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between text-xs text-[#63635E]">
          <span>{auditPagination ? `Trang ${auditPagination.current_page}/${auditPagination.last_page} · ${auditPagination.total} mục` : " "}</span>
          {auditPagination ? (
            <div className="flex gap-2">
              <ActionButton disabled={auditLoading || auditPagination.current_page <= 1} onClick={() => loadAudit?.({ ...auditFilters, page: auditPagination.current_page - 1 })}>Trước</ActionButton>
              <ActionButton disabled={auditLoading || auditPagination.current_page >= auditPagination.last_page} onClick={() => loadAudit?.({ ...auditFilters, page: auditPagination.current_page + 1 })}>Tiếp</ActionButton>
            </div>
          ) : null}
        </div>
      </section>
    </div>
  );
}

export function OrdersView({ rows, search, run, busy, openOrder }) {
  const count = (test) => rows.filter(test).length;
  const tabs = [
    { key: "all", label: "Tất cả" },
    { key: "cho", label: "Chờ xác nhận", test: (row) => row.trang_thai === "cho_xac_nhan" },
    { key: "xl", label: "Đang xử lý", test: (row) => ["da_xac_nhan", "dang_giao"].includes(row.trang_thai) },
    { key: "ht", label: "Hoàn thành", test: (row) => row.trang_thai === "hoan_thanh" },
    { key: "huy", label: "Hủy", test: (row) => ["yeu_cau_huy", "da_huy_hoan_kho"].includes(row.trang_thai) },
  ];

  return (
    <div className="space-y-6">
      <StatCards items={[
        { label: "Chờ xác nhận", value: count((row) => row.trang_thai === "cho_xac_nhan"), dot: "#B8862B" },
        { label: "Đang xử lý", value: count((row) => ["da_xac_nhan", "dang_giao"].includes(row.trang_thai)) },
        { label: "Hoàn thành", value: count((row) => row.trang_thai === "hoan_thanh") },
        { label: "Yêu cầu hủy / đã hủy", value: count((row) => ["yeu_cau_huy", "da_huy_hoan_kho"].includes(row.trang_thai)), dot: "#8B8B86" },
      ]} />
      <AdminDataTable
        rows={rows}
        search={search}
        tabs={tabs}
        searchText={(row) => `${row.ma_don_hang} ${row.ten_khach_hang} ${row.ten_nguoi_nhan} ${row.so_dien_thoai_nguoi_nhan} ${row.email_nguoi_nhan}`}
        emptyMessage="Chưa có đơn hàng nào."
        columns={[
          { label: "Mã đơn", render: (row) => <Person name={<span className="font-mono">{row.ma_don_hang}</span>} sub={dateTime(row.created_at)} /> },
          { label: "Khách hàng", render: (row) => <Person name={row.ten_nguoi_nhan || row.ten_khach_hang} sub={row.so_dien_thoai_nguoi_nhan} /> },
          { label: "Nhận hàng", render: (row) => (row.phuong_thuc_nhan === "nhan_tai_showroom" ? "Tại showroom" : "Giao tận nơi") },
          { label: "Thanh toán", render: (row) => <Person name={row.phuong_thuc_tt === "the" ? "Thẻ / VNPay" : "Tiền mặt (COD)"} sub={row.trang_thai_thanh_toan === "da_thanh_toan" ? "Đã thanh toán" : "Chưa thanh toán"} /> },
          { label: "Trạng thái", render: (row) => { const meta = ORDER_STATUS[row.trang_thai] || { label: row.trang_thai, tone: "gray" }; return <Chip tone={meta.tone}>{meta.label}</Chip>; } },
          { label: "Xác nhận bởi", render: (row) => row.nhan_vien_xac_nhan || "—" },
          { label: "Thành tiền", align: "right", render: (row) => formatMoney(row.thanh_tien) },
        ]}
        actions={(row) => {
          const next = NEXT_ORDER_STEP[row.trang_thai];
          return (
            <>
              <ActionButton onClick={() => openOrder(row.id)}>Chi tiết</ActionButton>
              {next ? <ActionButton tone="primary" disabled={busy} onClick={() => run("don-hang/cap-nhat-trang-thai", { don_hang_id: row.id, trang_thai: next.to }, `Đơn ${row.ma_don_hang}: ${next.label.toLowerCase()} thành công.`)}>{next.label}</ActionButton> : null}
              {row.trang_thai === "yeu_cau_huy" ? (
                <>
                  <ActionButton tone="danger" disabled={busy} onClick={() => run("don-hang/duyet-huy-hoan-kho", { don_hang_id: row.id, dong_y_huy: true }, "Đã duyệt hủy và hoàn kho.")}>Duyệt hủy</ActionButton>
                  <ActionButton disabled={busy} onClick={() => run("don-hang/duyet-huy-hoan-kho", { don_hang_id: row.id, dong_y_huy: false }, "Đã từ chối yêu cầu hủy.")}>Từ chối</ActionButton>
                </>
              ) : null}
            </>
          );
        }}
      />
    </div>
  );
}

export function InvoicesView({ rows, search, openOrder }) {
  return (
    <AdminDataTable
      rows={rows}
      search={search}
      searchText={(row) => `${row.ma_hoa_don} ${row.ten_khach_hang}`}
      emptyMessage="Chưa phát sinh hóa đơn. Hóa đơn được tạo khi đơn hàng hoàn thành."
      columns={[
        { label: "Số hóa đơn", render: (row) => <span className="font-mono font-semibold">{row.ma_hoa_don}</span> },
        { label: "Khách hàng", render: (row) => row.ten_khach_hang || "—" },
        { label: "Đơn hàng", render: (row) => (row.don_hang_id ? `DH-${String(row.don_hang_id).padStart(6, "0")}` : "—") },
        { label: "Ngày xuất", render: (row) => dateTime(row.ngay_xuat) },
        { label: "Thanh toán", render: (row) => <Chip tone={row.trang_thai_tt === "da_thanh_toan" ? "green" : "gold"}>{row.trang_thai_tt === "da_thanh_toan" ? "Đã thanh toán" : "Chưa thanh toán"}</Chip> },
        { label: "Tổng tiền", align: "right", render: (row) => formatMoney(row.tong_tien) },
      ]}
      actions={(row) => (row.don_hang_id ? <ActionButton onClick={() => openOrder(row.don_hang_id)}>Chi tiết / In PDF</ActionButton> : null)}
    />
  );
}

function LeadAssignmentCell({ row, staff, run, busy }) {
  const [selected, setSelected] = useState(row.assigned_to_admin_id ? String(row.assigned_to_admin_id) : "");
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setSelected(row.assigned_to_admin_id ? String(row.assigned_to_admin_id) : "");
  }, [row.assigned_to_admin_id]);

  const save = async () => {
    setSaving(true);
    const succeeded = await run("khach-hang/phan-lead", {
      khach_hang_id: row.id,
      admin_id: selected ? Number(selected) : null,
    }, `Đã cập nhật người phụ trách ${row.ho_ten}.`);
    if (!succeeded) setSelected(row.assigned_to_admin_id ? String(row.assigned_to_admin_id) : "");
    setSaving(false);
  };

  return (
    <div className="flex min-w-[220px] items-center gap-2">
      <select value={selected} disabled={busy || saving} onChange={(event) => setSelected(event.target.value)} className="min-w-0 flex-1 rounded-lg border border-[#E4E4E0] bg-white px-2 py-1.5 text-xs">
        <option value="">Chưa phân công</option>
        {staff.map((member) => <option key={member.id} value={member.id}>{member.ho_ten}</option>)}
      </select>
      <ActionButton tone="primary" disabled={busy || saving || selected === (row.assigned_to_admin_id ? String(row.assigned_to_admin_id) : "")} onClick={save}>
        {saving ? "..." : "Lưu"}
      </ActionButton>
    </div>
  );
}

export function CustomersView({ rows, assignableStaff = [], search, run, busy }) {
  return (
    <AdminDataTable
      rows={rows}
      search={search}
      searchText={(row) => `${row.ho_ten} ${row.email} ${row.so_dien_thoai} ${row.assigned_to_name || ""}`}
      emptyMessage="Chưa có khách hàng."
      columns={[
        { label: "Khách hàng", render: (row) => <Person name={row.ho_ten} sub={row.email} /> },
        { label: "Điện thoại", render: (row) => row.so_dien_thoai || "—" },
        ...(assignableStaff.length ? [{
          label: "Phụ trách",
          render: (row) => <LeadAssignmentCell row={row} staff={assignableStaff} run={run} busy={busy} />,
        }] : []),
        { label: "Ngày đăng ký", render: (row) => row.ngay_dang_ky || "—" },
        { label: "Đơn hàng", render: (row) => row.so_don_hang },
        { label: "Lịch hẹn", render: (row) => row.so_lich_hen },
        { label: "Trạng thái", render: (row) => <Chip tone={row.trang_thai === 1 ? "green" : "gray"}>{row.trang_thai === 1 ? "Hoạt động" : "Bị khóa"}</Chip> },
        { label: "Đã chi tiêu", align: "right", render: (row) => formatMoney(row.tong_chi_tieu) },
      ]}
    />
  );
}

export function ExpertsView({ rows, search }) {
  return (
    <AdminDataTable
      rows={rows}
      search={search}
      searchText={(row) => `${row.ho_ten} ${row.email} ${row.so_dien_thoai} ${row.chuc_danh} ${row.chuyen_mon.join(" ")}`}
      emptyMessage="Chưa có chuyên gia."
      columns={[
        { label: "Chuyên gia", render: (row) => <Person name={row.ho_ten} sub={row.chuc_danh} /> },
        { label: "Liên hệ", render: (row) => <Person name={row.so_dien_thoai || "—"} sub={row.email} /> },
        { label: "Kinh nghiệm", render: (row) => (row.so_nam_kinh_nghiem != null ? `${row.so_nam_kinh_nghiem} năm` : "—") },
        { label: "Chuyên môn", render: (row) => <div className="flex max-w-[260px] flex-wrap gap-1">{row.chuyen_mon.map((item) => <Chip key={item} tone="gray">{item}</Chip>)}</div> },
        { label: "Đánh giá", render: (row) => (row.diem ? `★ ${row.diem} (${row.so_danh_gia})` : "Chưa có") },
        { label: "Lịch đang giữ", render: (row) => `${row.so_lich} lịch · ${row.so_ngay_lam_viec} ngày làm` },
        { label: "Trạng thái", render: (row) => <Chip tone={row.trang_thai === 1 ? "green" : "gray"}>{row.trang_thai === 1 ? "Hoạt động" : "Tạm dừng"}</Chip> },
      ]}
    />
  );
}

export function RosterView({ rows, search }) {
  return (
    <AdminDataTable
      rows={rows}
      search={search}
      pageSize={10}
      searchText={(row) => `${row.ten_chuyen_gia} ${row.ngay_lam_viec} ${row.ca_lam_viec}`}
      emptyMessage="Chưa có lịch làm việc sắp tới."
      columns={[
        { label: "Ngày", render: (row) => formatDate(row.ngay_lam_viec) },
        { label: "Chuyên gia", render: (row) => <span className="font-semibold">{row.ten_chuyen_gia}</span> },
        { label: "Ca làm việc", render: (row) => row.ca_lam_viec || "—" },
        { label: "Lịch hẹn trong ngày", render: (row) => (row.so_lich ? <Chip tone="red">{row.so_lich} lịch</Chip> : <Chip tone="gray">Trống</Chip>) },
      ]}
    />
  );
}

function CreateStaffModal({ roles, managers, onClose, onSubmit, busy }) {
  const [form, setForm] = useState({
    ho_ten: "",
    email: "",
    so_dien_thoai: "",
    id_chuc_vu: "",
    manager_id: "",
    start_date: new Date().toISOString().slice(0, 10),
  });
  const set = (key) => (event) => setForm((current) => ({ ...current, [key]: event.target.value }));

  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <form
        onClick={(event) => event.stopPropagation()}
        onSubmit={(event) => {
          event.preventDefault();
          onSubmit({ ...form, id_chuc_vu: Number(form.id_chuc_vu), manager_id: form.manager_id ? Number(form.manager_id) : null });
        }}
        className="w-full max-w-xl space-y-4 rounded-2xl bg-white p-6"
      >
        <div>
          <h3 className="text-lg font-extrabold">Tạo nhân viên mới</h3>
          <p className="mt-1 text-xs text-[#63635E]">Nhân viên sẽ nhận liên kết một lần để tự kích hoạt và tạo mật khẩu.</p>
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="block text-sm font-medium">Họ tên
            <input required maxLength={255} value={form.ho_ten} onChange={set("ho_ten")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
          <label className="block text-sm font-medium">Email nhân viên
            <input required type="email" value={form.email} onChange={set("email")} placeholder="ten@gmail.com" className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
          <label className="block text-sm font-medium">Số điện thoại
            <input required type="tel" value={form.so_dien_thoai} onChange={set("so_dien_thoai")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
          <label className="block text-sm font-medium">Vai trò
            <select required value={form.id_chuc_vu} onChange={set("id_chuc_vu")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2.5">
              <option value="">Chọn vai trò</option>
              {roles.map((role) => <option key={role.id} value={role.id}>{role.ten}</option>)}
            </select>
          </label>
          <label className="block text-sm font-medium">Quản lý trực tiếp
            <select value={form.manager_id} onChange={set("manager_id")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2.5">
              <option value="">Chưa phân công</option>
              {managers.map((manager) => <option key={manager.id} value={manager.id}>{manager.ho_ten} · {manager.ten_chuc_vu}</option>)}
            </select>
          </label>
          <label className="block text-sm font-medium">Ngày bắt đầu
            <input required type="date" value={form.start_date} onChange={set("start_date")} className="mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2.5" />
          </label>
        </div>
        <div className="flex justify-end gap-2">
          <ActionButton onClick={onClose}>Hủy</ActionButton>
          <button type="submit" disabled={busy} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
            {busy ? "Đang tạo..." : "Tạo và gửi liên kết"}
          </button>
        </div>
      </form>
    </div>
  );
}

export function StaffView({ rows, roles = [], managers = [], search, run, busy }) {
  const [creating, setCreating] = useState(false);
  const [visibleRows, setVisibleRows] = useState(rows);
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [filtering, setFiltering] = useState(false);
  const [filterError, setFilterError] = useState("");
  const [reviewStaff, setReviewStaff] = useState(null);
  const [reviews, setReviews] = useState([]);
  const [reviewPagination, setReviewPagination] = useState({ page: 1, pages: 1, total: 0 });
  const [reviewLoading, setReviewLoading] = useState(false);
  const [reviewError, setReviewError] = useState("");

  useEffect(() => setVisibleRows(rows), [rows]);

  const loadStaffReviews = async (staff, page = 1) => {
    setReviewStaff(staff);
    setReviewLoading(true);
    setReviewError("");
    try {
      const result = await getWorkspaceData("admin", `workspace/nhan-vien/${staff.id}/danh-gia`, { page });
      const pagination = result?.reviews || {};
      setReviews(Array.isArray(pagination.data) ? pagination.data : []);
      setReviewPagination({
        page: Number(pagination.current_page) || 1,
        pages: Number(pagination.last_page) || 1,
        total: Number(pagination.total) || 0,
      });
    } catch (error) {
      setReviews([]);
      setReviewError(error?.response?.data?.message || "Không thể tải đánh giá của nhân viên.");
    } finally {
      setReviewLoading(false);
    }
  };

  const filterOrders = async (event) => {
    event.preventDefault();
    setFiltering(true);
    setFilterError("");
    try {
      const result = await getWorkspaceData("admin", "workspace/nhan-vien", {
        from: from || undefined,
        to: to || undefined,
      });
      setVisibleRows(Array.isArray(result?.nhan_vien) ? result.nhan_vien : []);
    } catch (error) {
      setFilterError(error?.response?.data?.message || "Không thể lọc số đơn theo thời gian.");
    } finally {
      setFiltering(false);
    }
  };

  return (
    <>
      <form onSubmit={filterOrders} className="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-[#E8E8E4] bg-white p-4">
        <label className="text-xs font-medium">Từ ngày
          <input type="date" value={from} onChange={(event) => setFrom(event.target.value)} className="mt-1 block rounded-lg border border-[#E4E4E0] px-3 py-2" />
        </label>
        <label className="text-xs font-medium">Đến ngày
          <input type="date" value={to} onChange={(event) => setTo(event.target.value)} className="mt-1 block rounded-lg border border-[#E4E4E0] px-3 py-2" />
        </label>
        <button type="submit" disabled={filtering} className="rounded-lg bg-[#151515] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
          {filtering ? "Đang lọc..." : "Lọc số đơn"}
        </button>
        {filterError ? <p role="alert" className="w-full text-xs text-[#AC0021]">{filterError}</p> : null}
      </form>
      <div className="mb-4 flex justify-end">
        <ActionButton tone="primary" onClick={() => setCreating(true)}>Tạo nhân viên mới</ActionButton>
      </div>
      <AdminDataTable
        rows={visibleRows}
        search={search}
        searchText={(row) => `${row.ho_ten} ${row.email} ${row.ten_chuc_vu} ${row.ten_quan_ly || ""}`}
        emptyMessage="Chưa có nhân viên."
        columns={[
          { label: "Nhân viên", render: (row) => <Person name={row.ho_ten} sub={row.email} /> },
          { label: "Điện thoại", render: (row) => row.so_dien_thoai || "—" },
          { label: "Vai trò", render: (row) => <Chip tone="gray">{row.ten_chuc_vu || "—"}</Chip> },
          { label: "Đánh giá", render: (row) => row.diem_danh_gia ? `${Number(row.diem_danh_gia).toFixed(1)} / 5 (${row.so_danh_gia})` : "Chưa có" },
          { label: "Quản lý trực tiếp", render: (row) => row.ten_quan_ly || "—" },
          { label: "Ngày bắt đầu", render: (row) => row.start_date || "—" },
          { label: "Đơn đã xác nhận", render: (row) => row.so_don_xac_nhan ?? 0 },
        ]}
        actions={(row) => Number(row.so_danh_gia) > 0
          ? <ActionButton disabled={reviewLoading} onClick={() => void loadStaffReviews(row)}>Xem đánh giá</ActionButton>
          : <span className="px-3 py-1.5 text-xs text-[#8A8A84]">Chưa có đánh giá</span>}
      />
      {reviewStaff ? (
        <StaffReviewsModal
          staff={reviewStaff}
          reviews={reviews}
          pagination={reviewPagination}
          loading={reviewLoading}
          error={reviewError}
          onClose={() => setReviewStaff(null)}
          onPageChange={(page) => void loadStaffReviews(reviewStaff, page)}
        />
      ) : null}
      {creating ? (
        <CreateStaffModal
          roles={roles}
          managers={managers}
          busy={busy}
          onClose={() => setCreating(false)}
          onSubmit={async (payload) => {
            if (await run("nhan-vien/create", payload, "Đã tạo nhân viên và gửi liên kết kích hoạt.")) setCreating(false);
          }}
        />
      ) : null}
    </>
  );
}

function StaffReviewsModal({ staff, reviews, pagination, loading, error, onClose, onPageChange }) {
  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <section role="dialog" aria-modal="true" aria-labelledby="staff-reviews-title" onClick={(event) => event.stopPropagation()} className="max-h-[85vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl">
        <div className="mb-4 flex items-start justify-between gap-4">
          <div>
            <h3 id="staff-reviews-title" className="text-lg font-extrabold">Đánh giá nhân viên</h3>
            <p className="mt-1 text-sm text-[#63635E]">{staff.ho_ten} · {pagination.total} đánh giá</p>
          </div>
          <ActionButton onClick={onClose}>Đóng</ActionButton>
        </div>
        {error ? <p role="alert" className="mb-3 rounded-lg bg-[#FDE8E8] p-3 text-sm text-[#AC0021]">{error}</p> : null}
        {loading ? <p className="py-8 text-center text-sm text-[#63635E]">Đang tải đánh giá...</p> : null}
        {!loading && !error && reviews.length === 0 ? <p className="py-8 text-center text-sm text-[#63635E]">Nhân viên chưa có đánh giá.</p> : null}
        {!loading && reviews.length > 0 ? (
          <div className="space-y-3">
            {reviews.map((review) => (
              <article key={review.id} className="rounded-xl border border-[#E8E8E4] p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-semibold text-[#8A6414]">{"★".repeat(Number(review.so_sao_nhan_vien) || 0)}{"☆".repeat(Math.max(0, 5 - (Number(review.so_sao_nhan_vien) || 0)))} <span className="text-[#17171A]">{review.so_sao_nhan_vien} / 5</span></p>
                  <time className="text-xs text-[#777a80]">{dateTime(review.created_at)}</time>
                </div>
                <p className="mt-2 whitespace-pre-wrap text-sm text-[#3D3D39]">{review.noi_dung_nhan_vien || "Khách hàng không để lại nhận xét."}</p>
              </article>
            ))}
          </div>
        ) : null}
        {pagination.pages > 1 ? (
          <div className="mt-4 flex items-center justify-between border-t border-[#ECECE9] pt-3 text-xs text-[#63635E]">
            <span>Trang {pagination.page} / {pagination.pages}</span>
            <div className="flex gap-2">
              <ActionButton disabled={loading || pagination.page <= 1} onClick={() => onPageChange(pagination.page - 1)}>Trước</ActionButton>
              <ActionButton disabled={loading || pagination.page >= pagination.pages} onClick={() => onPageChange(pagination.page + 1)}>Tiếp</ActionButton>
            </div>
          </div>
        ) : null}
      </section>
    </div>
  );
}

export function BaysView({ rows, search }) {
  const label = { 1: ["Hoạt động", "green"], 2: ["Bảo trì", "gray"], 0: ["Ngừng", "gray"] };
  return (
    <AdminDataTable
      rows={rows}
      search={search}
      searchText={(row) => `${row.ten_khu_vuc} ${row.ghi_chu}`}
      emptyMessage="Chưa có khu vực workshop."
      columns={[
        { label: "Khu vực", render: (row) => <Person name={row.ten_khu_vuc} sub={row.ghi_chu} /> },
        { label: "Trạng thái", render: (row) => { const [text, tone] = label[Number(row.trang_thai)] || ["—", "gray"]; return <Chip tone={tone}>{text}</Chip>; } },
        { label: "Lịch hôm nay", render: (row) => row.lich_hom_nay },
        { label: "Lịch sắp tới", render: (row) => row.lich_sap_toi },
      ]}
    />
  );
}
