import { useRef, useState } from "react";
import { ChevronRight, ChevronUp } from "lucide-react";

// Tên hiển thị theo khóa đã chuẩn hóa (bỏ dấu, bỏ _ - khoảng trắng, viết thường)
const NHAN = {
  dongxe: "Dòng xe",
  doixe: "Đời xe",
  dongco: "Động cơ",
  congsuat: "Công suất",
  momenxoan: "Mô men xoắn cực đại",
  hopso: "Hộp số",
  hedanhdong: "Hệ dẫn động",
  nhienlieu: "Nhiên liệu",
  tangtoc0100: "Tăng tốc 0 - 100 km/giờ",
  tangtoc0160: "Tăng tốc 0 - 160 km/giờ",
  tocdotoida: "Tốc độ tối đa",
  muctieuthuketthop: "Mức tiêu thụ kết hợp",
  ketthop: "Kết hợp",
  luongkhithaico2: "Lượng khí thải CO2",
  dungluongpin: "Dung lượng pin",
  dienap: "Điện áp",
  quangduongwltp: "Quãng đường WLTP",
  sacdctoida: "Công suất sạc DC",
  dai: "Dài",
  rong: "Rộng",
  cao: "Cao",
  chieudaicoso: "Chiều dài cơ sở",
  taitrongchophep: "Tải trọng cho phép",
  thetichkhoanghanhly: "Thể tích khoang hành lý",
};

// Nhóm hiển thị ở chế độ "Tất cả thông số" (cot 0 = cột trái, 1 = cột phải)
const NHOM = [
  { tieuDe: "Thông tin chung", cot: 0, khoa: ["dongxe", "doixe"] },
  { tieuDe: "Động cơ", cot: 0, khoa: ["dongco", "congsuat", "momenxoan", "hopso", "hedanhdong", "nhienlieu"] },
  { tieuDe: "Hiệu suất", cot: 0, khoa: ["tangtoc0100", "tangtoc0160", "tocdotoida"] },
  {
    tieuDe: "Mức tiêu thụ",
    cot: 1,
    khoa: ["muctieuthuketthop", "ketthop", "luongkhithaico2", "dungluongpin", "dienap", "quangduongwltp", "sacdctoida"],
  },
  {
    tieuDe: "Thân xe",
    cot: 1,
    khoa: ["dai", "rong", "cao", "chieudaicoso", "taitrongchophep", "thetichkhoanghanhly"],
  },
];

// Các dòng hiện ở bảng tóm tắt (bên phải ảnh xe)
const KHOA_NOI_BAT = [
  "congsuat", "momenxoan", "tangtoc0100", "tocdotoida",
  "muctieuthuketthop", "ketthop", "luongkhithaico2",
];

const MAU_DUONG = "border-[#C9C9C4]";

function ThuocNgang({ nhan, giaTri, className = "" }) {
  return (
    <div className={`text-center text-[14px] text-[#17171A] ${className}`}>
      <div className={`relative mb-2 border-t ${MAU_DUONG}`}>
        <span className={`absolute -top-1.5 left-0 h-3 border-l ${MAU_DUONG}`} />
        <span className={`absolute -top-1.5 right-0 h-3 border-r ${MAU_DUONG}`} />
      </div>
      {nhan}: {giaTri}
    </div>
  );
}

function HangThongSo({ nhan, giaTri, dam = false }) {
  return (
    <div className="flex items-start justify-between gap-6 border-b border-[#D5D5D2] py-4 text-[16px]">
      <span className={dam ? "font-semibold" : ""}>{nhan}</span>
      <span className="text-right">{giaTri}</span>
    </div>
  );
}

export default function ThongSoKyThuat({ xe }) {
  const [moRong, setMoRong] = useState(false);
  const vungChiTiet = useRef(null);

  const thongSo = xe.thongSoChiTiet.map((t) => ({
    ...t,
    nhan: NHAN[t.khoa] ?? t.nhan,
  }));
  const theoKhoa = new Map(thongSo.map((t) => [t.khoa, t]));

  // Bảng tóm tắt
  let noiBat = KHOA_NOI_BAT.map((k) => theoKhoa.get(k)).filter(Boolean);
  if (noiBat.length === 0) noiBat = thongSo.slice(0, 6);

  // Kích thước hiển thị quanh ảnh xe (chỉ hiện khi có dữ liệu)
  const cao = theoKhoa.get("cao")?.giaTri;
  const dai = theoKhoa.get("dai")?.giaTri;
  const chieuDaiCoSo = theoKhoa.get("chieudaicoso")?.giaTri;

  // Nhóm cho chế độ xem tất cả
  const daDung = new Set();
  const nhom = NHOM.map((n) => {
    const dong = n.khoa.map((k) => theoKhoa.get(k)).filter(Boolean);
    dong.forEach((d) => daDung.add(d.khoa));
    return { ...n, dong };
  }).filter((n) => n.dong.length > 0);
  const khac = thongSo.filter((t) => !daDung.has(t.khoa));
  if (khac.length > 0) nhom.push({ tieuDe: "Thông số khác", cot: 1, dong: khac });
  nhom.push({
    tieuDe: "Giá",
    cot: 0,
    dong: [{ khoa: "gia", nhan: "Giá tiêu chuẩn", giaTri: `${xe.gia}*` }],
  });
  const cot = [nhom.filter((n) => n.cot === 0), nhom.filter((n) => n.cot === 1)];

  const ghiChuGia =
    "* Giá niêm yết, bảng giá, thông số kỹ thuật và hình ảnh có thể thay đổi theo từng thời điểm mà không báo trước. Vui lòng liên hệ showroom để xác nhận cấu hình và giá chính xác.";

  const bamNut = () => {
    const seMo = !moRong;
    setMoRong(seMo);
    if (seMo) {
      setTimeout(() => vungChiTiet.current?.scrollIntoView({ behavior: "smooth", block: "start" }), 50);
    }
  };

  return (
    <section className="mt-10 bg-white px-[1.3rem] py-12">
      <h2 className="mb-10 text-center text-[34px] font-bold tracking-[-0.3px] text-[#17171A]">
        Thông số kỹ thuật
      </h2>

      <div className="mx-auto grid max-w-[1400px] items-center gap-10 lg:grid-cols-2">
        {/* ===== Ảnh xe + kích thước ===== */}
        <div className="mx-auto w-full max-w-[680px]">
          <div className="flex items-stretch">
            <div className="flex flex-1 items-center justify-center pt-10">
              {xe.anh ? (
                <img
                  src={xe.anh}
                  alt={xe.ten}
                  className="max-h-[320px] w-full object-contain mix-blend-multiply"
                  onError={(e) => { e.currentTarget.style.display = "none"; }}
                />
              ) : null}
            </div>

            {cao ? (
              <div className="relative ml-2 w-10 shrink-0">
                <span className="absolute -top-0 right-0 whitespace-nowrap text-[14px]">Cao: {cao}</span>
                <div className={`absolute inset-y-[22%] left-1/2 border-l ${MAU_DUONG}`}>
                  <span className={`absolute -left-1.5 top-0 w-3 border-t ${MAU_DUONG}`} />
                  <span className={`absolute -left-1.5 bottom-0 w-3 border-t ${MAU_DUONG}`} />
                </div>
              </div>
            ) : null}
          </div>

          {chieuDaiCoSo ? (
            <ThuocNgang nhan="Chiều dài cơ sở" giaTri={chieuDaiCoSo} className="mx-auto mt-4 w-[60%]" />
          ) : null}
          {dai ? <ThuocNgang nhan="Dài" giaTri={dai} className="mx-auto mt-4 w-[92%]" /> : null}
        </div>

        {/* ===== Bảng tóm tắt ===== */}
        <div>
          {thongSo.length === 0 ? (
            <p className="text-[14px] text-[#63635E]">Đang cập nhật thông số kỹ thuật.</p>
          ) : (
            <>
              {noiBat.map(({ khoa, nhan, giaTri }) => (
                <HangThongSo key={khoa} nhan={nhan} giaTri={giaTri} dam />
              ))}
              <HangThongSo nhan="Giá tiêu chuẩn" giaTri={`${xe.gia}*`} dam />

              <p className="mt-4 text-[13px] leading-[1.8] text-[#4A4A46]">{ghiChuGia}</p>

              <div className="mt-5 flex justify-end border-t border-[#D5D5D2] pt-5">
                <button
                  type="button"
                  onClick={bamNut}
                  aria-expanded={moRong}
                  className="flex items-center gap-3 bg-[#2F343B] px-6 py-4 text-[15px] text-white transition hover:bg-[#17171A]"
                >
                  {moRong ? <ChevronUp className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                  {moRong ? "Thu gọn thông số" : "Tất cả thông số"}
                </button>
              </div>
            </>
          )}
        </div>
      </div>

      {/* ===== Tất cả thông số ===== */}
      {moRong && thongSo.length > 0 ? (
        <div ref={vungChiTiet} className="mx-auto mt-16 max-w-[1400px] scroll-mt-[90px]">
          <div className="grid gap-x-10 lg:grid-cols-2">
            {cot.map((nhomTrongCot, i) => (
              <div key={i}>
                {nhomTrongCot.map((n) => (
                  <div key={n.tieuDe} className="mb-12">
                    <h3 className="border-b border-[#17171A] px-3 pb-3 text-[28px] font-light text-[#17171A]">
                      {n.tieuDe}
                    </h3>
                    {n.dong.map(({ khoa, nhan, giaTri }) => (
                      <div
                        key={khoa}
                        className="flex items-start justify-between gap-6 border-b border-[#E3E3E0] px-3 py-3.5 text-[15px] last:border-b-0"
                      >
                        <span>{nhan}</span>
                        <span className="text-right">{giaTri}</span>
                      </div>
                    ))}
                  </div>
                ))}
                {i === 1 ? (
                  <p className="px-3 pt-2 text-[14px] leading-[1.8] text-[#4A4A46]">{ghiChuGia}</p>
                ) : null}
              </div>
            ))}
          </div>
        </div>
      ) : null}
    </section>
  );
}