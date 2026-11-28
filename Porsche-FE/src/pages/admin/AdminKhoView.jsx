import { useCallback, useEffect, useMemo, useState } from "react";
import { History, ImagePlus, PackagePlus, X } from "lucide-react";
import AdminDataTable, { ActionButton, Chip, StatCards } from "./AdminDataTable";
import {
  adjustInventoryStock, deleteInventoryItem, getInventory, getInventoryHistory, getStorageImageUrl, saveInventoryItem,
} from "../../api/WorkspaceApi";
import { errorMessage, formatMoney } from "../chuyengia/workspace/expertUi";

const input = "mt-1 w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2 text-sm outline-none focus:border-[#AC0021]";
const CAR_SPECS = [
  ["dong_co", "Động cơ"], ["cong_suat", "Công suất"], ["momen_xoan", "Mô-men xoắn"], ["hop_so", "Hộp số"],
  ["he_dan_dong", "Hệ dẫn động"], ["tang_toc_0_100", "Tăng tốc 0-100"], ["van_toc_toi_da", "Vận tốc tối đa"],
];

const compactMoney = (value) => {
  const amount = Number(value) || 0;
  if (amount >= 1e9) return `${(amount / 1e9).toLocaleString("vi-VN", { maximumFractionDigits: 2 })} tỷ ₫`;
  if (amount >= 1e6) return `${(amount / 1e6).toLocaleString("vi-VN", { maximumFractionDigits: 0 })} triệu ₫`;
  return formatMoney(amount);
};

const lines = (text) => text.split(/\r?\n|,/).map((item) => item.trim()).filter(Boolean);

function Modal({ title, onClose, children, wide = false }) {
  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <div onClick={(event) => event.stopPropagation()} className={`max-h-[92vh] w-full overflow-y-auto rounded-2xl bg-white p-6 ${wide ? "max-w-3xl" : "max-w-md"}`}>
        <div className="mb-4 flex items-center justify-between gap-3">
          <h3 className="text-lg font-extrabold">{title}</h3>
          <button type="button" onClick={onClose} aria-label="Đóng" className="rounded-lg p-1.5 hover:bg-[#F1F1EF]"><X className="h-4 w-4" /></button>
        </div>
        {children}
      </div>
    </div>
  );
}

function Field({ label, children, className = "" }) {
  return <label className={`block text-sm font-medium ${className}`}>{label}{children}</label>;
}

function initialForm(type, item) {
  const base = { ten: item?.ten ?? "", gia: item?.gia ?? "", mo_ta: item?.mo_ta ?? "", trang_thai: String(item?.trang_thai ?? 1), so_luong: "" };
  if (type === "xe") {
    return {
      ...base, ma_san_pham: item?.ma ?? "", mau_xe_id: item?.mau_xe_id ?? "", danh_muc_id: item?.danh_muc_id ?? "", gia_khuyen_mai: item?.gia_khuyen_mai ?? "",
      ...Object.fromEntries(CAR_SPECS.map(([key]) => [key, item?.thong_so?.[key] ?? ""])),
    };
  }
  return {
    ...base, hang: item?.hang ?? "", loai: item?.nhom_key ?? "", bao_hanh: item?.bao_hanh ?? 0,
    bao_gom: (item?.bao_gom ?? []).join("\n"), dong_xe: (item?.dong_xe ?? []).join("\n"),
  };
}

function ProductFormModal({ type, item, meta, onClose, onSaved }) {
  const editing = Boolean(item);
  const [form, setForm] = useState(() => initialForm(type, item));
  const [file, setFile] = useState(null);
  const [saving, setSaving] = useState(false);
  const [problem, setProblem] = useState("");
  const preview = useMemo(() => (file ? URL.createObjectURL(file) : getStorageImageUrl(item?.anh)), [file, item]);
  useEffect(() => () => { if (file && preview) URL.revokeObjectURL(preview); }, [file, preview]);
  const set = (key) => (event) => setForm((current) => ({ ...current, [key]: event.target.value }));

  const submit = async (event) => {
    event.preventDefault();
    const body = new FormData();
    Object.entries(form).forEach(([key, value]) => {
      if (key === "so_luong" && editing) return;
      if (key === "bao_gom" || key === "dong_xe") body.append(key, JSON.stringify(lines(value)));
      else if (value !== "" && value !== null && value !== undefined) body.append(key, value);
    });
    if (file) body.append("anh_file", file);
    setSaving(true);
    try {
      const result = await saveInventoryItem(type, item?.id, body);
      onSaved(result.message);
    } catch (err) {
      setProblem(errorMessage(err, "Không thể lưu sản phẩm."));
    } finally {
      setSaving(false);
    }
  };

  const isCar = type === "xe";
  return (
    <Modal title={`${editing ? "Sửa" : "Thêm"} ${isCar ? "xe" : "phụ tùng"}`} onClose={onClose} wide>
      <form onSubmit={submit} className="space-y-4">
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Tên sản phẩm *" className="sm:col-span-2"><input required value={form.ten} onChange={set("ten")} maxLength={255} className={input} /></Field>
          {isCar ? (
            <>
              <Field label="Dòng xe *">
                <select required value={form.mau_xe_id} onChange={set("mau_xe_id")} className={input}>
                  <option value="">Chọn dòng xe</option>
                  {meta.mau_xe.map((model) => <option key={model.id} value={model.id}>{model.ten}</option>)}
                </select>
              </Field>
              <Field label="Mã sản phẩm (tự tạo nếu để trống)"><input value={form.ma_san_pham} onChange={set("ma_san_pham")} maxLength={100} className={input} /></Field>
              <Field label="Danh mục">
                <select value={form.danh_muc_id} onChange={set("danh_muc_id")} className={input}>
                  <option value="">Không chọn</option>
                  {meta.danh_muc.map((cat) => <option key={cat.id} value={cat.id}>{cat.ten}</option>)}
                </select>
              </Field>
            </>
          ) : (
            <>
              <Field label="Hãng *"><input required value={form.hang} onChange={set("hang")} maxLength={255} className={input} /></Field>
              <Field label="Nhóm phụ tùng *">
                <select required value={form.loai} onChange={set("loai")} className={input}>
                  <option value="">Chọn nhóm</option>
                  {meta.nhom_phu_tung.map((group) => <option key={group.key} value={group.key}>{group.ten}</option>)}
                </select>
              </Field>
              <Field label="Bảo hành (tháng)"><input type="number" min="0" value={form.bao_hanh} onChange={set("bao_hanh")} className={input} /></Field>
            </>
          )}
          <Field label="Giá bán (₫) *"><input required type="number" min="0" step="1000" value={form.gia} onChange={set("gia")} className={input} /></Field>
          {isCar ? <Field label="Giá khuyến mãi (₫)"><input type="number" min="0" step="1000" value={form.gia_khuyen_mai} onChange={set("gia_khuyen_mai")} className={input} /></Field> : null}
          {editing ? null : <Field label="Tồn kho ban đầu *"><input required type="number" min="0" value={form.so_luong} onChange={set("so_luong")} className={input} /></Field>}
          <Field label="Trạng thái">
            <select value={form.trang_thai} onChange={set("trang_thai")} className={input}>
              <option value="1">Đang bán</option>
              <option value="0">Ngừng bán</option>
            </select>
          </Field>
        </div>

        <Field label="Mô tả"><textarea rows={3} value={form.mo_ta} onChange={set("mo_ta")} className={input} /></Field>

        {isCar ? (
          <div className="grid gap-3 sm:grid-cols-2">
            {CAR_SPECS.map(([key, label]) => <Field key={key} label={label}><input value={form[key]} onChange={set(key)} maxLength={255} className={input} /></Field>)}
          </div>
        ) : (
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Bộ sản phẩm bao gồm (mỗi dòng một mục)"><textarea rows={4} value={form.bao_gom} onChange={set("bao_gom")} className={input} /></Field>
            <Field label="Dòng xe tương thích (mỗi dòng một mục)"><textarea rows={4} value={form.dong_xe} onChange={set("dong_xe")} className={input} /></Field>
          </div>
        )}

        <div className="flex items-center gap-4">
          <span className="flex h-20 w-28 items-center justify-center overflow-hidden rounded-xl border border-dashed border-[#D9D9D4] bg-[#FAFAF9]">
            {preview ? <img src={preview} alt="" className="h-full w-full object-cover" /> : <ImagePlus className="h-6 w-6 text-[#8A8A85]" />}
          </span>
          <Field label="Ảnh sản phẩm (JPG, PNG, WEBP tối đa 4 MB)">
            <input type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => setFile(event.target.files?.[0] ?? null)} className="mt-1 block text-sm" />
          </Field>
        </div>

        {problem ? <p role="alert" className="rounded-lg bg-[#FDE8E8] px-3 py-2 text-sm text-[#AC0021]">{problem}</p> : null}
        <div className="flex justify-end gap-2 border-t border-[#ECECE9] pt-4">
          <ActionButton onClick={onClose}>Hủy</ActionButton>
          <button type="submit" disabled={saving} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-60">{saving ? "Đang lưu..." : editing ? "Lưu thay đổi" : "Thêm vào kho"}</button>
        </div>
      </form>
    </Modal>
  );
}

const STOCK_MODES = [
  { key: "nhap", label: "Nhập kho" },
  { key: "xuat", label: "Xuất kho" },
  { key: "kiem_ke", label: "Kiểm kê" },
];

function StockModal({ item, onClose, onSaved }) {
  const [mode, setMode] = useState("nhap");
  const [quantity, setQuantity] = useState("");
  const [reason, setReason] = useState("");
  const [saving, setSaving] = useState(false);
  const [problem, setProblem] = useState("");
  const qty = Number(quantity) || 0;
  const after = mode === "nhap" ? item.ton_kho + qty : mode === "xuat" ? item.ton_kho - qty : qty;

  const submit = async (event) => {
    event.preventDefault();
    setSaving(true);
    try {
      const result = await adjustInventoryStock(item.loai, item.id, { loai_giao_dich: mode, so_luong: qty, ly_do: reason.trim() || undefined });
      onSaved(result.message);
    } catch (err) {
      setProblem(errorMessage(err, "Không thể điều chỉnh tồn kho."));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal title={`Tồn kho · ${item.ten}`} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <div className="flex gap-1 rounded-full bg-[#F6F5F2] p-1">
          {STOCK_MODES.map((option) => (
            <button key={option.key} type="button" onClick={() => setMode(option.key)} className={`flex-1 rounded-full px-3 py-2 text-xs font-semibold ${mode === option.key ? "bg-[#0B0B0D] text-white" : "text-[#3D3D39]"}`}>{option.label}</button>
          ))}
        </div>
        <Field label={mode === "kiem_ke" ? "Số lượng thực tế đếm được" : "Số lượng"}>
          <input required autoFocus type="number" min={mode === "kiem_ke" ? 0 : 1} value={quantity} onChange={(event) => setQuantity(event.target.value)} className={input} />
        </Field>
        <Field label="Lý do / phiếu tham chiếu"><input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={200} placeholder="Ví dụ: Nhập lô hàng NCC tháng 11" className={input} /></Field>
        <p className="rounded-xl bg-[#F6F5F2] p-3 text-sm">Tồn hiện tại <b>{item.ton_kho}</b> → sau điều chỉnh <b className={after < 0 ? "text-[#AC0021]" : ""}>{quantity === "" ? "—" : after}</b></p>
        {problem ? <p role="alert" className="rounded-lg bg-[#FDE8E8] px-3 py-2 text-sm text-[#AC0021]">{problem}</p> : null}
        <div className="flex justify-end gap-2"><ActionButton onClick={onClose}>Hủy</ActionButton><button type="submit" disabled={saving || quantity === "" || after < 0} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">{saving ? "Đang lưu..." : "Xác nhận"}</button></div>
      </form>
    </Modal>
  );
}

function HistoryModal({ item, onClose }) {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    let active = true;
    getInventoryHistory(item.loai, item.id)
      .then((result) => { if (active) setRows(result); })
      .catch((err) => { if (active) setError(errorMessage(err, "Không tải được lịch sử kho.")); });
    return () => { active = false; };
  }, [item]);
  const when = (value) => new Date(value.replace(" ", "T") + "Z").toLocaleString("vi-VN", { timeZone: "Asia/Ho_Chi_Minh" });

  return (
    <Modal title={`Lịch sử kho · ${item.ten}`} onClose={onClose} wide>
      {error ? <p className="text-sm text-[#AC0021]">{error}</p> : null}
      {!rows && !error ? <p className="py-8 text-center text-sm text-[#63635E]">Đang tải...</p> : null}
      {rows ? (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="text-[11px] uppercase tracking-wide text-[#63635E]"><tr><th className="py-2">Thời gian</th><th>Loại</th><th className="text-right">Số lượng</th><th className="pl-4">Lý do</th><th>Người thực hiện</th></tr></thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id} className="border-t border-[#ECECE9]">
                  <td className="whitespace-nowrap py-2.5">{when(row.created_at)}</td>
                  <td><Chip tone={row.loai === "nhap" ? "green" : "red"}>{row.loai === "nhap" ? "Nhập" : "Xuất"}</Chip></td>
                  <td className="text-right font-semibold">{row.loai === "nhap" ? "+" : "−"}{row.so_luong}</td>
                  <td className="pl-4">{row.ly_do || "—"}</td>
                  <td className="whitespace-nowrap text-[#63635E]">{row.nguoi_thuc_hien || "Hệ thống"}</td>
                </tr>
              ))}
              {!rows.length ? <tr><td colSpan={5} className="py-8 text-center text-[#63635E]">Chưa có biến động kho.</td></tr> : null}
            </tbody>
          </table>
        </div>
      ) : null}
    </Modal>
  );
}

function DeleteModal({ item, onClose, onDeleted }) {
  const [problem, setProblem] = useState("");
  const [busy, setBusy] = useState(false);
  const confirm = async () => {
    setBusy(true);
    try {
      const result = await deleteInventoryItem(item.loai, item.id);
      onDeleted(result.message);
    } catch (err) {
      setProblem(errorMessage(err, "Không thể xóa sản phẩm."));
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal title="Xóa sản phẩm" onClose={onClose}>
      <p className="text-sm">Bạn chắc chắn muốn xóa <b>{item.ten}</b>? Thao tác này không thể hoàn tác.</p>
      {problem ? <div className="mt-3"><p role="alert" className="rounded-lg bg-[#FDE8E8] px-3 py-2 text-sm text-[#AC0021]">{problem}</p></div> : null}
      <div className="mt-5 flex justify-end gap-2"><ActionButton onClick={onClose}>Hủy</ActionButton><button type="button" disabled={busy} onClick={confirm} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-60">{busy ? "Đang xóa..." : "Xóa sản phẩm"}</button></div>
    </Modal>
  );
}

export default function AdminKhoView({ search }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [dialog, setDialog] = useState(null);

  const load = useCallback(async () => {
    try {
      setData(await getInventory());
      setError("");
    } catch (err) {
      setError(errorMessage(err, "Không thể tải dữ liệu kho."));
    }
  }, []);

  useEffect(() => {
    let active = true;
    Promise.resolve().then(() => { if (active) void load(); });
    return () => { active = false; };
  }, [load]);

  const done = (message) => { setDialog(null); setError(""); setNotice(message); void load(); };

  const items = useMemo(() => data?.items ?? [], [data]);
  const low = data?.nguong_sap_het ?? 2;
  const stats = useMemo(() => [
    { label: "Tổng mặt hàng", value: items.length, dot: "#17171A" },
    { label: "Sắp hết hàng", value: items.filter((i) => i.ton_kho > 0 && i.ton_kho <= low).length, dot: "#B8862B" },
    { label: "Hết hàng", value: items.filter((i) => i.ton_kho === 0).length, dot: "#AC0021" },
    { label: "Giá trị tồn kho", value: compactMoney(items.reduce((sum, i) => sum + i.gia * i.ton_kho, 0)), dot: "#1F7A3D" },
  ], [items, low]);

  const tabs = useMemo(() => {
    const count = (test) => items.filter(test).length;
    return [
      { key: "all", label: `Tất cả (${items.length})` },
      { key: "xe", label: `Xe (${count((i) => i.loai === "xe")})`, test: (i) => i.loai === "xe" },
      { key: "phu_tung", label: `Phụ tùng (${count((i) => i.loai === "phu_tung")})`, test: (i) => i.loai === "phu_tung" },
      { key: "low", label: `Sắp hết (${count((i) => i.ton_kho > 0 && i.ton_kho <= low)})`, test: (i) => i.ton_kho > 0 && i.ton_kho <= low },
      { key: "out", label: `Hết hàng (${count((i) => i.ton_kho === 0)})`, test: (i) => i.ton_kho === 0 },
      { key: "off", label: `Ngừng bán (${count((i) => !i.trang_thai)})`, test: (i) => !i.trang_thai },
    ];
  }, [items, low]);

  if (!data) {
    return error
      ? <p role="alert" className="rounded-xl border border-[#F6C9C9] bg-[#FDE8E8] px-4 py-3 text-sm text-[#AC0021]">{error}</p>
      : <p className="py-16 text-center text-sm text-[#63635E]">Đang tải dữ liệu kho...</p>;
  }

  const { quyen } = data;
  const canAdjust = (item) => quyen.nhap_xuat && (item.loai === "phu_tung" || quyen.quan_ly);

  return (
    <div className="space-y-4">
      {error ? <p role="alert" className="rounded-xl border border-[#F6C9C9] bg-[#FDE8E8] px-4 py-3 text-sm text-[#AC0021]">{error}</p> : null}
      {notice ? <p role="status" className="rounded-xl border border-[#BFE5CD] bg-[#E4F5EA] px-4 py-3 text-sm text-[#1F7A3D]">{notice}</p> : null}
      <StatCards items={stats} />
      <AdminDataTable
        rows={items}
        search={search}
        tabs={tabs}
        pageSize={10}
        searchText={(row) => `${row.ten} ${row.ma ?? ""} ${row.nhom ?? ""}`}
        emptyMessage="Chưa có sản phẩm."
        toolbar={quyen.quan_ly ? (
          <div className="flex gap-2">
            <button type="button" onClick={() => setDialog({ kind: "form", type: "xe" })} className="inline-flex items-center gap-1.5 rounded-lg bg-[#AC0021] px-3 py-2 text-xs font-semibold text-white"><PackagePlus className="h-3.5 w-3.5" /> Thêm xe</button>
            <button type="button" onClick={() => setDialog({ kind: "form", type: "phu_tung" })} className="inline-flex items-center gap-1.5 rounded-lg bg-[#17171A] px-3 py-2 text-xs font-semibold text-white"><PackagePlus className="h-3.5 w-3.5" /> Thêm phụ tùng</button>
          </div>
        ) : null}
        columns={[
          {
            label: "Sản phẩm",
            render: (row) => (
              <div className="flex items-center gap-3">
                <span className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-[#F1F1EF]">
                  {row.anh ? <img src={getStorageImageUrl(row.anh)} alt="" className="h-full w-full object-cover" /> : <ImagePlus className="h-4 w-4 text-[#8A8A85]" />}
                </span>
                <div className="min-w-0"><p className="font-semibold">{row.ten}</p><p className="text-xs text-[#63635E]">{row.ma || "—"}</p></div>
              </div>
            ),
          },
          { label: "Loại", render: (row) => <div className="space-y-1"><Chip tone={row.loai === "xe" ? "dark" : "gray"}>{row.loai === "xe" ? "Xe" : "Phụ tùng"}</Chip><p className="text-xs text-[#63635E]">{row.nhom}</p></div> },
          { label: "Tồn kho", render: (row) => <Chip tone={row.ton_kho === 0 ? "red" : row.ton_kho <= low ? "gold" : "green"}>{row.ton_kho === 0 ? "Hết hàng" : `${row.ton_kho} sản phẩm`}</Chip> },
          { label: "Giá bán", align: "right", render: (row) => formatMoney(row.gia) },
          { label: "Trạng thái", render: (row) => <Chip tone={row.trang_thai ? "green" : "gray"}>{row.trang_thai ? "Đang bán" : "Ngừng bán"}</Chip> },
        ]}
        actions={(row) => (
          <>
            {canAdjust(row) ? <ActionButton onClick={() => setDialog({ kind: "stock", item: row })}>Nhập / xuất</ActionButton> : null}
            {quyen.nhap_xuat ? <ActionButton onClick={() => setDialog({ kind: "history", item: row })}><History className="inline h-3.5 w-3.5" /></ActionButton> : null}
            {quyen.quan_ly ? <ActionButton onClick={() => setDialog({ kind: "form", type: row.loai, item: row })}>Sửa</ActionButton> : null}
            {quyen.quan_ly ? (
              <span title={row.co_giao_dich ? "Đã phát sinh đơn hàng, hãy chuyển sang Ngừng bán" : undefined}>
                <ActionButton tone="danger" disabled={row.co_giao_dich} onClick={() => setDialog({ kind: "delete", item: row })}>Xóa</ActionButton>
              </span>
            ) : null}
          </>
        )}
      />
      {!quyen.quan_ly ? <p className="text-xs text-[#63635E]">Tài khoản của bạn chỉ có quyền {quyen.nhap_xuat ? "nhập/xuất tồn kho" : "xem"} sản phẩm.</p> : null}

      {dialog?.kind === "form" ? <ProductFormModal type={dialog.type} item={dialog.item} meta={data} onClose={() => setDialog(null)} onSaved={done} /> : null}
      {dialog?.kind === "stock" ? <StockModal item={dialog.item} onClose={() => setDialog(null)} onSaved={done} /> : null}
      {dialog?.kind === "history" ? <HistoryModal item={dialog.item} onClose={() => setDialog(null)} /> : null}
      {dialog?.kind === "delete" ? <DeleteModal item={dialog.item} onClose={() => setDialog(null)} onDeleted={done} /> : null}
    </div>
  );
}
