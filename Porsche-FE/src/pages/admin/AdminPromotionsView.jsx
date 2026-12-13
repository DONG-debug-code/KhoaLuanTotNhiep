import { useState } from "react";
import { Plus, Tag } from "lucide-react";
import { formatMoney } from "../chuyengia/workspace/expertUi";

const EMPTY_FORM = {
  code: "",
  mo_ta: "",
  loai: "phan_tram",
  gia_tri: "",
  gia_tri_don_hang_toi_thieu: "0",
  giam_toi_da: "",
  gia_san_pham_toi_da: "",
  gioi_han_moi_khach: "",
  so_luong: "100",
  ngay_bat_dau: "",
  ngay_ket_thuc: "",
  trang_thai: true,
  cong_khai: true,
};

const toDateTimeInput = (value) => value ? String(value).replace(" ", "T").slice(0, 16) : "";
const displayDate = (value) => value
  ? new Date(`${String(value).replace(" ", "T").replace(/Z$/, "")}Z`).toLocaleString("vi-VN", { timeZone: "Asia/Ho_Chi_Minh" })
  : "Không giới hạn";

function PromotionModal({ voucher, onClose, onSubmit, busy }) {
  const [form, setForm] = useState(voucher ? {
    code: voucher.code,
    mo_ta: voucher.mo_ta || "",
    loai: voucher.loai,
    gia_tri: String(voucher.gia_tri),
    gia_tri_don_hang_toi_thieu: String(voucher.gia_tri_don_hang_toi_thieu ?? 0),
    giam_toi_da: voucher.giam_toi_da ?? "",
    gia_san_pham_toi_da: voucher.gia_san_pham_toi_da ?? "",
    gioi_han_moi_khach: voucher.gioi_han_moi_khach ?? "",
    so_luong: String(voucher.so_luong),
    ngay_bat_dau: toDateTimeInput(voucher.ngay_bat_dau),
    ngay_ket_thuc: toDateTimeInput(voucher.ngay_ket_thuc),
    trang_thai: Boolean(voucher.trang_thai),
    cong_khai: Boolean(voucher.cong_khai),
  } : EMPTY_FORM);
  const [formError, setFormError] = useState("");
  const set = (key) => (event) => {
    const value = event.target.type === "checkbox" ? event.target.checked : event.target.value;
    setForm((current) => ({ ...current, [key]: value }));
  };
  const submit = async (event) => {
    event.preventDefault();
    setFormError("");
    const payload = {
      ...form,
      ...(voucher ? { id: voucher.id } : {}),
      gia_tri: Number(form.gia_tri),
      gia_tri_don_hang_toi_thieu: Number(form.gia_tri_don_hang_toi_thieu),
      giam_toi_da: form.giam_toi_da === "" ? null : Number(form.giam_toi_da),
      gia_san_pham_toi_da: form.gia_san_pham_toi_da === "" ? null : Number(form.gia_san_pham_toi_da),
      gioi_han_moi_khach: form.gioi_han_moi_khach === "" ? null : Number(form.gioi_han_moi_khach),
      so_luong: Number(form.so_luong),
      ngay_bat_dau: form.ngay_bat_dau ? form.ngay_bat_dau.replace("T", " ") : null,
      ngay_ket_thuc: form.ngay_ket_thuc ? form.ngay_ket_thuc.replace("T", " ") : null,
    };
    const result = await onSubmit(payload);
    if (!result) setFormError("Không lưu được mã. Vui lòng kiểm tra thông tin hoặc thử lại.");
    else onClose();
  };
  const inputClass = "mt-1 w-full rounded-lg border border-[#E4E4E0] px-3 py-2 text-sm outline-none focus:border-[#17171A]";

  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
      <form onSubmit={submit} onClick={(event) => event.stopPropagation()} className="max-h-[92vh] w-full max-w-2xl space-y-4 overflow-y-auto rounded-2xl bg-white p-5 sm:p-6">
        <h2 className="text-lg font-extrabold">{voucher ? "Chỉnh sửa mã khuyến mãi" : "Tạo mã khuyến mãi"}</h2>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="text-xs font-medium">Mã giảm giá
            <input required maxLength={100} value={form.code} onChange={set("code")} className={inputClass} placeholder="VD: PORSCHE10" />
          </label>
          <label className="text-xs font-medium">Loại giảm giá
            <select value={form.loai} onChange={set("loai")} className={inputClass}>
              <option value="phan_tram">Phần trăm</option>
              <option value="tien_mat">Số tiền cố định</option>
            </select>
          </label>
          <label className="text-xs font-medium">Mức giảm {form.loai === "phan_tram" ? "(%)" : "(VNĐ)"}
            <input required type="number" min="1" max={form.loai === "phan_tram" ? "100" : undefined} value={form.gia_tri} onChange={set("gia_tri")} className={inputClass} />
          </label>
          <label className="text-xs font-medium">Đơn hàng tối thiểu (VNĐ)
            <input required type="number" min="0" value={form.gia_tri_don_hang_toi_thieu} onChange={set("gia_tri_don_hang_toi_thieu")} className={inputClass} />
          </label>
          {form.loai === "phan_tram" ? (
            <label className="text-xs font-medium">Giảm tối đa (VNĐ, tùy chọn)
              <input type="number" min="0" value={form.giam_toi_da} onChange={set("giam_toi_da")} className={inputClass} />
            </label>
          ) : null}
          <label className="text-xs font-medium">Chỉ áp dụng sản phẩm dưới giá (VNĐ, tùy chọn)
            <input type="number" min="0" value={form.gia_san_pham_toi_da} onChange={set("gia_san_pham_toi_da")} className={inputClass} />
          </label>
          <label className="text-xs font-medium">Lượt dùng tối đa mỗi khách
            <input type="number" min="1" value={form.gioi_han_moi_khach} onChange={set("gioi_han_moi_khach")} className={inputClass} placeholder="Không giới hạn" />
          </label>
          <label className="text-xs font-medium">Tổng lượt sử dụng
            <input required type="number" min={voucher ? voucher.so_lan_da_dung : 1} value={form.so_luong} onChange={set("so_luong")} className={inputClass} />
          </label>
          <label className="text-xs font-medium">Bắt đầu
            <input type="datetime-local" value={form.ngay_bat_dau} onChange={set("ngay_bat_dau")} className={inputClass} />
          </label>
          <label className="text-xs font-medium">Kết thúc
            <input type="datetime-local" value={form.ngay_ket_thuc} onChange={set("ngay_ket_thuc")} className={inputClass} />
          </label>
        </div>
        <label className="block text-xs font-medium">Mô tả
          <textarea maxLength={1000} rows={2} value={form.mo_ta} onChange={set("mo_ta")} className={inputClass} />
        </label>
        <label className="flex items-center gap-2 text-xs font-medium">
          <input type="checkbox" checked={form.trang_thai} onChange={set("trang_thai")} />
          Kích hoạt mã
        </label>
        <p className="text-xs text-[#63635E]">Mã mới được công khai cho khách hàng đã đăng nhập; khách có thể xem tại mục Voucher và nhập mã khi đặt hàng.</p>
        {formError ? <p role="alert" className="text-xs text-[#AC0021]">{formError}</p> : null}
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded-lg border border-[#E4E4E0] px-4 py-2 text-xs font-semibold">Đóng</button>
          <button type="submit" disabled={busy} className="rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">{busy ? "Đang lưu..." : "Lưu mã"}</button>
        </div>
      </form>
    </div>
  );
}

export default function AdminPromotionsView({ rows, run, remove, busy }) {
  const [editing, setEditing] = useState(undefined);
  const [search, setSearch] = useState("");
  const filtered = rows.filter((row) => `${row.code} ${row.mo_ta || ""}`.toLowerCase().includes(search.toLowerCase()));

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-[#63635E]">Tạo và quản lý mã giảm giá; mã đã cấp hoặc đã dùng chỉ có thể khóa để bảo toàn lịch sử.</p>
        <button type="button" onClick={() => setEditing(null)} className="inline-flex items-center gap-2 rounded-lg bg-[#AC0021] px-4 py-2 text-xs font-semibold text-white"><Plus className="h-4 w-4" /> Tạo mã khuyến mãi</button>
      </div>
      <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Tìm mã hoặc mô tả..." className="w-full rounded-lg border border-[#E4E4E0] bg-white px-3 py-2 text-sm sm:max-w-sm" />
      {filtered.length ? (
        <div className="overflow-x-auto rounded-xl border border-[#E8E8E4] bg-white">
          <table className="w-full min-w-[900px] text-left text-xs">
            <thead className="bg-[#F6F5F2] text-[#63635E]"><tr>
              <th className="px-4 py-3">Mã ưu đãi</th><th className="px-4 py-3">Mức giảm</th><th className="px-4 py-3">Thời hạn</th>
              <th className="px-4 py-3">Đã dùng</th><th className="px-4 py-3">Trạng thái</th><th className="px-4 py-3 text-right">Thao tác</th>
            </tr></thead>
            <tbody className="divide-y divide-[#F1F1EF]">
              {filtered.map((row) => {
                const used = Number(row.so_lan_da_dung) || 0;
                const hasUsageHistory = Number(row.so_lan_lich_su) > 0;
                const assigned = Number(row.so_lan_da_cap) || 0;
                return (
                  <tr key={row.id}>
                    <td className="px-4 py-3"><p className="font-mono font-bold text-[#AC0021]">{row.code}</p><p className="mt-1 max-w-xs text-[#777a80]">{row.mo_ta || "—"}</p></td>
                    <td className="px-4 py-3 font-semibold">{row.loai === "phan_tram" ? `${row.gia_tri}%` : formatMoney(row.gia_tri)}{row.giam_toi_da ? <span className="block font-normal text-[#777a80]">Tối đa {formatMoney(row.giam_toi_da)}</span> : null}</td>
                    <td className="px-4 py-3">{displayDate(row.ngay_bat_dau)}<span className="block text-[#777a80]">đến {displayDate(row.ngay_ket_thuc)}</span></td>
                    <td className="px-4 py-3">{used} / {row.so_luong}</td>
                    <td className="px-4 py-3"><span className={`rounded-full px-2 py-1 font-semibold ${row.trang_thai ? "bg-[#E4F5EA] text-[#1F7A3A]" : "bg-[#FDE8E8] text-[#AC0021]"}`}>{row.trang_thai ? "Đang hoạt động" : "Đã khóa"}</span></td>
                    <td className="px-4 py-3"><div className="flex justify-end gap-2">
                      <button type="button" disabled={busy} onClick={() => setEditing(row)} className="rounded-md border border-[#E4E4E0] px-2.5 py-1.5 font-semibold">Sửa</button>
                      <button type="button" disabled={busy} onClick={() => void run("khuyen-mai/change-status", { id: row.id, trang_thai: !row.trang_thai }, row.trang_thai ? "Đã khóa mã khuyến mãi." : "Đã kích hoạt mã khuyến mãi.")} className="rounded-md border border-[#E4E4E0] px-2.5 py-1.5 font-semibold">{row.trang_thai ? "Khóa" : "Mở"}</button>
                      {!hasUsageHistory && assigned === 0 ? <button type="button" disabled={busy} onClick={() => window.confirm(`Xóa mã ${row.code}?`) && void remove(`khuyen-mai/delete/${row.id}`, "Đã xóa mã khuyến mãi.")} className="rounded-md border border-[#F0C9CE] px-2.5 py-1.5 font-semibold text-[#AC0021]">Xóa</button> : null}
                    </div></td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="rounded-xl border border-dashed border-[#D7D7D3] bg-white p-10 text-center text-sm text-[#63635E]"><Tag className="mx-auto mb-2 h-6 w-6" />Chưa có mã khuyến mãi phù hợp.</div>
      )}
      {editing !== undefined ? (
        <PromotionModal
          voucher={editing}
          busy={busy}
          onClose={() => setEditing(undefined)}
          onSubmit={(payload) => run(
            editing ? "khuyen-mai/update" : "khuyen-mai/create",
            payload,
            editing ? "Đã cập nhật mã khuyến mãi." : "Đã tạo mã khuyến mãi."
          )}
        />
      ) : null}
    </section>
  );
}
