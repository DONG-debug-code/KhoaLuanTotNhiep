import { useEffect, useState } from "react";
import {
  ArrowDown, ArrowRight, ArrowUp, Building2, CalendarDays, ChevronDown, CircleCheck, Clock3, CreditCard, Download,
  Ellipsis, FileText, Globe, HandCoins, Boxes, Phone, RefreshCw, Receipt, ShoppingBag, Store, TrendingUp,
  TriangleAlert, Trophy, UserPlus, UserRoundCog, Users, Wallet,
} from "lucide-react";
import { downloadRevenueReport, getWorkspaceData } from "../../api/WorkspaceApi";
import { errorMessage, formatMoney } from "../chuyengia/workspace/expertUi";

const PERIODS = [{ value: 7, label: "7 ngày gần nhất" }, { value: 30, label: "30 ngày gần nhất" }, { value: 90, label: "90 ngày gần nhất" }];

const METRIC_ICONS = {
  tong_doanh_thu: Wallet, thuc_nhan: HandCoins, tong_don: ShoppingBag, don_thanh_cong: CircleCheck,
  don_dang_xu_ly: RefreshCw, tong_khach: Users, khach_moi: UserPlus, aov: TrendingUp,
};
const CHANNEL_ICONS = { website: Globe, showroom: Store, dai_ly: Building2, hotline: Phone };
const ALERT_ICONS = { dong_ho: Clock3, hoan_tien: Receipt, kho: Boxes, hoa_don: FileText, chuyen_gia: UserRoundCog };
const ALERT_STYLES = {
  nguy_cap: { box: "border-[#F6C9C9] bg-[#FDECEC]", icon: "bg-[#F9D5D5] text-[#AC0021]" },
  canh_bao: { box: "border-[#EBD7A8] bg-[#FBF3E2]", icon: "bg-[#F4E5BF] text-[#8A6414]" },
  thong_tin: { box: "border-[#E6E6E3] bg-[#F6F5F2]", icon: "bg-white text-[#4A4A46]" },
};
const PAYMENT_COLORS = ["#AC0021", "#4A4A46", "#B8862B", "#B7B7B2"];
const TX_STATUS = {
  da_tat_toan: { label: "Đã tất toán", cls: "bg-[#17171A] text-white", dot: "bg-white" },
  cho_xu_ly: { label: "Chờ xử lý", cls: "border border-[#EBD7A8] bg-[#FBF1DC] text-[#8A6414]", dot: "bg-[#B8862B]" },
  da_hoan_tien: { label: "Đã hoàn tiền", cls: "border border-[#F6C9C9] bg-[#FDE8E8] text-[#AC0021]", dot: "bg-[#AC0021]" },
  that_bai: { label: "Thất bại", cls: "border border-[#E6E6E3] bg-[#EEEEEB] text-[#63635E]", dot: "bg-[#8A8A85]" },
};

const decimal = (value, digits = 2) => Number(value).toLocaleString("vi-VN", { maximumFractionDigits: digits });

function compactMoney(value) {
  const amount = Number(value) || 0;
  if (amount >= 1e9) return `${decimal(amount / 1e9)} tỷ ₫`;
  if (amount >= 1e6) return `${decimal(amount / 1e6, 0)} triệu ₫`;
  return formatMoney(amount);
}

function axisMoney(value) {
  if (value >= 1e9) return `${decimal(value / 1e9)} tỷ`;
  if (value >= 1e6) return `${decimal(value / 1e6, 0)} tr`;
  return String(value);
}

function Card({ title, subtitle, right, children, className = "" }) {
  return (
    <section className={`rounded-2xl border border-[#ECECE9] bg-white p-5 ${className}`}>
      <div className="mb-4 flex items-start justify-between gap-3">
        <div>
          <h2 className="text-[16.5px] font-extrabold tracking-tight">{title}</h2>
          {subtitle ? <p className="mt-1 text-[13.5px] text-[#63635E]">{subtitle}</p> : null}
        </div>
        {right}
      </div>
      {children}
    </section>
  );
}

function Delta({ value }) {
  if (value === null || value === undefined) {
    return <span className="rounded-md bg-[#EEEEEB] px-2 py-0.5 text-[12.3px] font-bold text-[#63635E]">Mới</span>;
  }
  const up = value >= 0;
  const Icon = up ? ArrowUp : ArrowDown;
  return (
    <span className={`inline-flex items-center gap-0.5 rounded-md px-2 py-0.5 text-[12.3px] font-bold ${up ? "bg-[#E4F5EA] text-[#1F7A3D]" : "bg-[#FDE8E8] text-[#AC0021]"}`}>
      <Icon className="h-3 w-3" />{decimal(Math.abs(value), 1)}%
    </span>
  );
}

function MetricTile({ metric, periodLabel }) {
  const Icon = METRIC_ICONS[metric.key] || Wallet;
  const highlight = metric.key === "don_dang_xu_ly";
  const value = metric.loai === "tien" ? compactMoney(metric.gia_tri) : Number(metric.gia_tri).toLocaleString("vi-VN");
  return (
    <div className={`rounded-xl border bg-[#FAFAF9] p-3.5 ${highlight ? "border-[#F2B8BF]" : "border-[#ECECE9]"}`}>
      <div className="flex items-center gap-2.5">
        <span className={`flex h-8 w-8 items-center justify-center rounded-lg ${metric.key === "tong_doanh_thu" ? "bg-[#FDE8E8] text-[#AC0021]" : "bg-[#EEEEEB] text-[#4A4A46]"}`}><Icon className="h-4 w-4" /></span>
        <p className="text-[13.5px] text-[#4A4A46]">{metric.nhan}</p>
      </div>
      <p className="mt-3 text-[26px] font-extrabold leading-none tracking-tight">{value}</p>
      <p className="mt-2.5 flex flex-wrap items-center gap-1.5 text-[12.3px] text-[#63635E]"><Delta value={metric.chenh_lech} /> so với {periodLabel} trước</p>
    </div>
  );
}

function niceScale(max) {
  const raw = Math.max(max, 1) / 4;
  const magnitude = 10 ** Math.floor(Math.log10(raw));
  const step = [1, 2, 2.5, 5, 10].find((n) => n * magnitude >= raw) * magnitude;
  return { step, max: step * 4 };
}

function smoothPath(points, minY, maxY) {
  if (points.length < 2) return "";
  const clamp = (v) => Math.min(maxY, Math.max(minY, v));
  let d = `M ${points[0].x} ${points[0].y}`;
  for (let i = 0; i < points.length - 1; i += 1) {
    const p0 = points[i - 1] || points[i];
    const p1 = points[i];
    const p2 = points[i + 1];
    const p3 = points[i + 2] || p2;
    d += ` C ${p1.x + (p2.x - p0.x) / 6} ${clamp(p1.y + (p2.y - p0.y) / 6)}, ${p2.x - (p3.x - p1.x) / 6} ${clamp(p2.y - (p3.y - p1.y) / 6)}, ${p2.x} ${p2.y}`;
  }
  return d;
}

function RevenueChart({ points }) {
  const [hover, setHover] = useState(null);
  const W = 800, H = 300, L = 62, R = 16, T = 16, B = 32;
  const scale = niceScale(Math.max(0, ...points.map((p) => p.doanh_thu)));
  const x = (i) => L + (points.length > 1 ? i / (points.length - 1) : 0.5) * (W - L - R);
  const y = (v) => T + (1 - v / scale.max) * (H - T - B);
  const coords = points.map((p, i) => ({ x: x(i), y: y(p.doanh_thu) }));
  const line = smoothPath(coords, T, H - B);
  const area = line ? `${line} L ${x(points.length - 1)} ${H - B} L ${x(0)} ${H - B} Z` : "";
  const labelStep = Math.max(1, Math.ceil((points.length - 1) / 5));
  const labelIdx = points.map((_, i) => i).filter((i) => i % labelStep === 0 || i === points.length - 1)
    .filter((i) => i === points.length - 1 || points.length - 1 - i >= labelStep / 2);

  const onMove = (event) => {
    const rect = event.currentTarget.getBoundingClientRect();
    const px = ((event.clientX - rect.left) / rect.width) * W;
    const idx = Math.round(((px - L) / (W - L - R)) * (points.length - 1));
    setHover(Math.min(points.length - 1, Math.max(0, idx)));
  };

  const active = hover === null ? null : points[hover];
  const tipLeft = hover === null ? 0 : Math.min(88, Math.max(12, (x(hover) / W) * 100));

  return (
    <div className="relative">
      <svg viewBox={`0 0 ${W} ${H}`} className="h-auto w-full" onMouseMove={onMove} onMouseLeave={() => setHover(null)} role="img" aria-label="Biểu đồ doanh thu theo ngày">
        <defs>
          <linearGradient id="revenueFill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="#AC0021" stopOpacity="0.32" />
            <stop offset="100%" stopColor="#AC0021" stopOpacity="0.02" />
          </linearGradient>
        </defs>
        {[0, 1, 2, 3, 4].map((tick) => {
          const value = tick * scale.step;
          return (
            <g key={tick}>
              <line x1={L} x2={W - R} y1={y(value)} y2={y(value)} stroke="#ECECE9" strokeDasharray="3 4" />
              <text x={L - 10} y={y(value) + 4} textAnchor="end" fontSize="11" fill="#8A8A85">{value === 0 ? "0" : axisMoney(value)}</text>
            </g>
          );
        })}
        {area ? <path d={area} fill="url(#revenueFill)" /> : null}
        {line ? <path d={line} fill="none" stroke="#AC0021" strokeWidth="2.5" strokeLinecap="round" /> : null}
        {labelIdx.map((i) => (
          <text key={points[i].ngay} x={x(i)} y={H - 8} textAnchor="middle" fontSize="11" fill="#8A8A85">{points[i].nhan}</text>
        ))}
        {hover !== null ? (
          <g>
            <line x1={x(hover)} x2={x(hover)} y1={T} y2={H - B} stroke="#AC0021" strokeOpacity="0.35" />
            <circle cx={x(hover)} cy={y(active.doanh_thu)} r="5" fill="#fff" stroke="#AC0021" strokeWidth="2.5" />
          </g>
        ) : null}
      </svg>
      {active ? (
        <div className="pointer-events-none absolute top-1 -translate-x-1/2 rounded-xl border border-[#ECECE9] bg-white px-3 py-2 text-[13.5px] shadow-lg" style={{ left: `${tipLeft}%` }}>
          <p className="font-semibold text-[#63635E]">{active.nhan}</p>
          <p className="mt-0.5 text-[15.3px] font-extrabold">{compactMoney(active.doanh_thu)}</p>
          <p className="text-[#63635E]">{active.so_don} đơn</p>
        </div>
      ) : null}
      <p className="mt-2 text-[12.3px] text-[#8A8A85]">Di chuột lên biểu đồ để xem doanh thu từng mốc thời gian</p>
    </div>
  );
}

function Skeleton() {
  return <p className="py-24 text-center text-[15.3px] text-[#63635E]">Đang tải dữ liệu doanh thu...</p>;
}

export default function AdminRevenueDashboard({ onNavigate, onOpenOrder, onAlertCount }) {
  const [days, setDays] = useState(30);
  const [reloadKey, setReloadKey] = useState(0);
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [exporting, setExporting] = useState(false);

  useEffect(() => {
    let active = true;
    getWorkspaceData("admin", "workspace/doanh-thu", { ngay: days })
      .then((result) => {
        if (!active) return;
        setData(result);
        setError("");
        onAlertCount(result.can_xu_ly.length);
      })
      .catch((err) => { if (active) setError(errorMessage(err, "Không thể tải dữ liệu doanh thu.")); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [days, reloadKey, onAlertCount]);

  const changeDays = (value) => { setLoading(true); setDays(Number(value)); };
  const reload = () => { setLoading(true); setReloadKey((key) => key + 1); };

  const exportReport = async () => {
    setExporting(true);
    try {
      await downloadRevenueReport(days);
    } catch (err) {
      setError(errorMessage(err, "Không thể xuất báo cáo."));
    } finally {
      setExporting(false);
    }
  };

  const periodLabel = `${days} ngày`;
  const gop = data?.doanh_thu_gop;
  const payments = data?.phuong_thuc_thanh_toan;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="max-w-2xl">
          <p className="text-[13.5px] font-semibold uppercase tracking-wide text-[#63635E]">Tổng quan / Tài chính</p>
          <h1 className="mt-2 text-[30px] font-extrabold tracking-tight">Trung tâm doanh thu</h1>
          <p className="mt-1.5 text-[15.3px] text-[#63635E]">Chỉ số bán hàng hợp nhất giữa website, showroom, đại lý và hotline: doanh thu, đơn hàng, khách hàng và giá trị đơn trung bình trong cùng một màn hình.</p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <label className="relative inline-flex h-12 items-center gap-2 rounded-xl border border-[#E6E6E3] bg-white pl-3.5 pr-9 text-[15.3px] font-semibold">
            <CalendarDays className="h-4 w-4" />
            <select value={days} onChange={(event) => changeDays(event.target.value)} aria-label="Khoảng thời gian" className="cursor-pointer appearance-none bg-transparent pr-2 outline-none">
              {PERIODS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
            </select>
            <ChevronDown className="pointer-events-none absolute right-3 h-4 w-4" />
          </label>
          <button type="button" onClick={exportReport} disabled={exporting || !data} className="inline-flex h-12 items-center gap-2 rounded-xl border border-[#E6E6E3] bg-white px-4 text-[15.3px] font-semibold disabled:opacity-60">
            <Download className="h-4 w-4" /> {exporting ? "Đang xuất..." : "Xuất báo cáo"}
          </button>
          <button type="button" onClick={() => onNavigate("invoices")} className="inline-flex h-12 items-center gap-2 rounded-xl bg-[#AC0021] px-5 text-[15.3px] font-semibold text-white">
            <FileText className="h-4 w-4" /> Quản lý hóa đơn
          </button>
        </div>
      </div>

      {error ? <p role="alert" className="rounded-xl border border-[#F6C9C9] bg-[#FDE8E8] px-4 py-3 text-[15.3px] text-[#AC0021]">{error}</p> : null}
      {!data ? (loading ? <Skeleton /> : null) : (
        <div className={`space-y-4 transition-opacity ${loading ? "opacity-60" : ""}`}>
          <Card
            title="Chỉ số nhanh"
            right={
              <button type="button" onClick={reload} className="inline-flex items-center gap-1.5 text-[13.5px] text-[#63635E] hover:text-[#17171A]">
                <RefreshCw className={`h-3.5 w-3.5 ${loading ? "animate-spin" : ""}`} /> Cập nhật {data.cap_nhat_luc}
              </button>
            }
            subtitle={`${data.ky.tu_ngay} – ${data.ky.den_ngay} · ${PERIODS.find((p) => p.value === days)?.label}`}
          >
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              {data.chi_so.map((metric) => <MetricTile key={metric.key} metric={metric} periodLabel={periodLabel} />)}
            </div>
          </Card>

          <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <Card
              title="Doanh thu gộp"
              subtitle="Tổng giá trị đơn hàng ghi nhận, chưa trừ phí và hoàn tiền"
              right={<div className="flex items-center gap-2"><span className="inline-flex items-center gap-1.5 rounded-full bg-[#F1F1EF] px-3 py-1 text-[13.5px] font-semibold"><span className="h-2 w-2 rounded-full bg-[#AC0021]" /> Doanh thu gộp</span><Delta value={gop.chenh_lech} /></div>}
            >
              <div className="mb-4 flex flex-wrap items-end gap-x-10 gap-y-3">
                <div>
                  <p className="text-[38px] font-extrabold tracking-tight">{compactMoney(gop.tong)}</p>
                  <p className="mt-1 text-[13.5px] text-[#63635E]">Tổng doanh thu · {PERIODS.find((p) => p.value === days)?.label}</p>
                </div>
                <div><p className="text-[12.3px] font-semibold uppercase tracking-wide text-[#8A8A85]">Thực nhận</p><p className="mt-1 text-[16.5px] font-extrabold">{compactMoney(gop.thuc_nhan)}</p></div>
                <div><p className="text-[12.3px] font-semibold uppercase tracking-wide text-[#8A8A85]">Tỷ lệ thành công</p><p className="mt-1 text-[16.5px] font-extrabold">{decimal(gop.ty_le_thanh_cong, 1)}%</p></div>
              </div>
              <RevenueChart key={days} points={gop.bieu_do} />
            </Card>

            <Card title="Phương thức thanh toán" subtitle="Tỷ trọng doanh thu theo hình thức thanh toán" right={<span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#F1F1EF]"><CreditCard className="h-4 w-4" /></span>}>
              <div className="space-y-3.5">
                {payments.muc.length ? payments.muc.map((item, index) => (
                  <div key={item.key}>
                    <div className="flex justify-between text-[15.3px]"><span className="font-medium">{item.ten}</span><span className="font-bold">{decimal(item.ty_trong, 0)}%</span></div>
                    <div className="mt-2 h-2 rounded-full bg-[#EEEEEB]"><div className="h-2 rounded-full" style={{ width: `${item.ty_trong}%`, background: PAYMENT_COLORS[index % PAYMENT_COLORS.length] }} /></div>
                    <p className="mt-1 text-[13.5px] text-[#63635E]">{compactMoney(item.so_tien)} · {item.so_don} đơn</p>
                  </div>
                )) : <p className="text-[15.3px] text-[#63635E]">Chưa có giao dịch trong kỳ.</p>}
                <div className="rounded-xl bg-[#F6F5F2] p-3">
                  <div className="flex items-center justify-between text-[15.3px]"><span className="text-[#63635E]">Tổng đã đối soát</span><span className="text-[16.5px] font-extrabold">{compactMoney(payments.da_doi_soat)}</span></div>
                  <p className="mt-2 text-[13.5px] text-[#63635E]">{payments.don_da_doi_soat}/{payments.tong_don} đơn đã ghi nhận thanh toán</p>
                </div>
              </div>
            </Card>
          </div>

          <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <Card
              title="Giao dịch gần đây"
              subtitle="Dòng tiền vào theo từng đơn hàng gần nhất"
              right={<button type="button" onClick={() => onNavigate("orders")} className="inline-flex items-center gap-1 text-[15.3px] font-semibold text-[#AC0021]">Xem tất cả <ArrowRight className="h-4 w-4" /></button>}
              className="overflow-hidden"
            >
              <div className="-mx-5 -mb-5 overflow-x-auto border-t border-[#ECECE9]">
                <table className="w-full min-w-[720px] text-[15.3px]">
                  <thead>
                    <tr className="text-[12.3px] font-semibold uppercase tracking-wide text-[#63635E]">
                      <th className="px-5 py-2.5 text-left">Mã đơn</th><th className="px-3 py-2.5 text-left">Kênh</th>
                      <th className="px-3 py-2.5 text-right">Tổng tiền</th><th className="px-3 py-2.5 text-right">Phí</th>
                      <th className="px-3 py-2.5 text-right">Thực nhận</th><th className="px-3 py-2.5 text-left">Trạng thái</th>
                      <th className="px-5 py-2.5 text-right">Chi tiết</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#ECECE9] border-t border-[#ECECE9]">
                    {data.giao_dich_gan_day.map((tx) => {
                      const ChannelIcon = CHANNEL_ICONS[tx.kenh] || Globe;
                      const status = TX_STATUS[tx.trang_thai] || TX_STATUS.cho_xu_ly;
                      return (
                        <tr key={tx.id}>
                          <td className="whitespace-nowrap px-5 py-2.5"><p className="font-bold">#{tx.ma_don}</p><p className="text-[13.5px] text-[#63635E]">{tx.thoi_gian}</p></td>
                          <td className="px-3 py-2.5"><span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-[#EEEEEB] px-2.5 py-1 text-[13.5px] font-medium"><ChannelIcon className="h-3.5 w-3.5" />{tx.kenh_ten}</span></td>
                          <td className="whitespace-nowrap px-3 py-2.5 text-right font-bold">{formatMoney(tx.tong_tien)}</td>
                          <td className="whitespace-nowrap px-3 py-2.5 text-right text-[#63635E]">{tx.phi ? `-${formatMoney(tx.phi)}` : "—"}</td>
                          <td className="whitespace-nowrap px-3 py-2.5 text-right font-bold">{formatMoney(tx.thuc_nhan)}</td>
                          <td className="px-3 py-2.5"><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-3 py-1 text-[13.5px] font-semibold ${status.cls}`}><span className={`h-1.5 w-1.5 rounded-full ${status.dot}`} />{status.label}</span></td>
                          <td className="px-5 py-2.5 text-right"><button type="button" onClick={() => onOpenOrder(tx.id)} aria-label={`Xem chi tiết đơn ${tx.ma_don}`} className="rounded-lg border border-[#E6E6E3] bg-white p-2 hover:bg-[#F6F5F2]"><Ellipsis className="h-4 w-4" /></button></td>
                        </tr>
                      );
                    })}
                    {!data.giao_dich_gan_day.length ? <tr><td colSpan={7} className="px-5 py-6 text-center text-[#63635E]">Chưa có giao dịch.</td></tr> : null}
                  </tbody>
                </table>
              </div>
            </Card>

            <Card title="Cần xử lý hôm nay" subtitle="Cảnh báo tự động từ hệ thống vận hành" right={<span className="inline-flex items-center gap-1 rounded-full bg-[#FDE8E8] px-2.5 py-1 text-[13.5px] font-bold text-[#AC0021]"><TriangleAlert className="h-3.5 w-3.5" />{data.can_xu_ly.length}</span>}>
              <div className="space-y-2">
                {data.can_xu_ly.length ? data.can_xu_ly.map((alert) => {
                  const Icon = ALERT_ICONS[alert.bieu_tuong] || TriangleAlert;
                  const style = ALERT_STYLES[alert.muc_do] || ALERT_STYLES.thong_tin;
                  return (
                    <div key={alert.tieu_de} className={`flex gap-2.5 rounded-xl border p-3 ${style.box}`}>
                      <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${style.icon}`}><Icon className="h-4 w-4" /></span>
                      <div className="min-w-0">
                        <p className="text-[15.3px] font-bold">{alert.tieu_de}</p>
                        <p className="mt-0.5 text-[13.5px] text-[#4A4A46]">{alert.mo_ta}</p>
                        <button type="button" onClick={() => onNavigate(alert.dich_den)} className="mt-2 inline-flex items-center gap-1 text-[13.5px] font-bold">{alert.hanh_dong} <ArrowRight className="h-3.5 w-3.5" /></button>
                      </div>
                    </div>
                  );
                }) : <p className="rounded-xl bg-[#E4F5EA] p-4 text-[15.3px] text-[#1F7A3D]">Không có việc tồn đọng. Mọi thứ đang vận hành ổn định.</p>}
              </div>
            </Card>
          </div>

          <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <Card title="Hiệu quả theo kênh bán" subtitle="Số đơn và doanh thu phân bổ theo nguồn tiếp cận" right={<span className="rounded-full bg-[#F1F1EF] px-3 py-1 text-[13.5px] font-semibold">{data.kenh_ban.tong_don} đơn</span>}>
              <div className="space-y-2">
                {data.kenh_ban.muc.map((channel) => {
                  const Icon = CHANNEL_ICONS[channel.key] || Globe;
                  return (
                    <div key={channel.key} className="rounded-xl border border-[#ECECE9] bg-[#FAFAF9] p-3">
                      <div className="flex flex-wrap items-center justify-between gap-2 text-[15.3px]">
                        <span className="flex items-center gap-3 font-semibold"><Icon className="h-4 w-4 text-[#4A4A46]" />{channel.ten}</span>
                        <span className="flex items-center gap-4"><span className="text-[13.5px] text-[#63635E]">{channel.so_don} đơn</span><span className="font-extrabold">{compactMoney(channel.doanh_thu)}</span></span>
                      </div>
                      <div className="mt-3 flex items-center gap-3">
                        <div className="h-1.5 flex-1 rounded-full bg-[#E6E6E3]"><div className="h-1.5 rounded-full bg-[#17171A]" style={{ width: `${channel.ty_trong}%` }} /></div>
                        <span className="w-10 text-right text-[13.5px] text-[#63635E]">{decimal(channel.ty_trong, 0)}%</span>
                      </div>
                    </div>
                  );
                })}
              </div>
            </Card>

            <Card title="Bán chạy trong kỳ" subtitle="Xếp theo doanh thu thu về" right={<span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#F1F1EF]"><Trophy className="h-4 w-4" /></span>}>
              <div className="space-y-2">
                {data.ban_chay.length ? data.ban_chay.map((item, index) => (
                  <div key={`${item.loai}-${item.ten}`} className="flex items-center gap-3 rounded-xl border border-[#ECECE9] bg-[#FAFAF9] p-3">
                    <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-[15.3px] font-bold ${index === 0 ? "bg-[#AC0021] text-white" : "bg-[#EEEEEB]"}`}>{index + 1}</span>
                    <div className="min-w-0 flex-1"><p className="truncate text-[15.3px] font-bold">{item.ten}</p><p className="truncate text-[13.5px] text-[#63635E]">{item.mo_ta}</p></div>
                    <div className="text-right"><p className="text-[15.3px] font-extrabold">{compactMoney(item.doanh_thu)}</p><p className="text-[12.3px] text-[#63635E]">đã bán {item.da_ban}</p></div>
                  </div>
                )) : <p className="text-[15.3px] text-[#63635E]">Chưa có sản phẩm bán ra trong kỳ.</p>}
              </div>
            </Card>
          </div>
        </div>
      )}
    </div>
  );
}
