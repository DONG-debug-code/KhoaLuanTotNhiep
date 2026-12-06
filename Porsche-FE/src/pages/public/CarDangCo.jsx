import { useEffect, useState } from "react";
import { BadgeCheck } from "lucide-react";
import { useLocation } from "react-router-dom";
import { CarItem } from "./CarItem";
import { getXeDangBanClient } from "../../api/PublicApi";
import { CarCarousel } from "./CarCarousel";

const BO_LOC = ["Tất cả", "911", "718", "Taycan", "Panamera", "Cayenne", "Macan"];

function layDongXe(xe) {
  const tenXe = `${xe.mauXe || ""} ${xe.ten || ""}`.toLocaleLowerCase();
  return BO_LOC.slice(1).find((dong) => (
    new RegExp(`(^|[^a-z0-9])${dong.toLocaleLowerCase()}([^a-z0-9]|$)`).test(tenXe)
  )) || xe.mauXe || "Porsche";
}

function layNgayNhap(ngay) {
  if (!ngay) return "Đang cập nhật";
  const ngayHopLe = new Date(String(ngay).replace(" ", "T"));
  return Number.isNaN(ngayHopLe.getTime()) ? "Đang cập nhật" : ngayHopLe.toLocaleDateString("vi-VN");
}

function chuyenDoiXe(sanPham) {
  const dong = layDongXe(sanPham);
  return {
    ...sanPham,
    slug: String(sanPham.id),
    dong,
    trangThai: sanPham.soLuong > 0 ? "Sẵn xe" : "Đã bán",
    soLuongHienThi: `${sanPham.soLuong} xe`,
    dongXe: sanPham.mauXe || dong,
    ngayNhap: layNgayNhap(sanPham.created_at),
  };
}

export const CarDangCo = () => {
  const location = useLocation();
  const [danhSachXe, setDanhSachXe] = useState([]);
  const [locDang, setLocDang] = useState("Tất cả");
  const [tuKhoa, setTuKhoa] = useState("");
  const [dangTai, setDangTai] = useState(true);
  const [loi, setLoi] = useState("");

  useEffect(() => {
    let active = true;
    getXeDangBanClient()
      .then((data) => {
        if (active) setDanhSachXe(data.map(chuyenDoiXe));
      })
      .catch((error) => {
        if (active) {
          setLoi(error.response?.data?.message || error.message || "Không tải được danh sách xe.");
        }
      })
      .finally(() => {
        if (active) setDangTai(false);
      });

    return () => {
      active = false;
    };
  }, []);

  // Nhận từ khóa từ ô tìm kiếm trên Navbar
  useEffect(() => {
    if (typeof location.state?.tuKhoa !== "string") return;
    setTuKhoa(location.state.tuKhoa);
    setLocDang("Tất cả");
  }, [location.key, location.state]);

  const xeLoc = danhSachXe.filter((xe) => {
    const khopDong = locDang === "Tất cả" || xe.dong === locDang;
    const tuKhoaChuanHoa = tuKhoa.trim().toLocaleLowerCase();
    const khopTuKhoa = !tuKhoaChuanHoa
      || `${xe.ten} ${xe.dong}`.toLocaleLowerCase().includes(tuKhoaChuanHoa);
    return khopDong && khopTuKhoa;
  });

  return (
    <div id="xe-dang-ban" className="scroll-mt-[80px] relative min-h-screen px-[1.3rem] bg-[#FAFAF9] font-sans text-[#17171A]">
      <div className="flex items-start justify-between gap-6 border-b border-[#ECECE9] pb-7 pt-10 max-[860px]:flex-col max-[860px]:pb-5 max-[860px]:pt-7">
        <div>
          <h1 className="mb-3 text-[34px] font-extrabold tracking-[-0.3px]">
            Xe Porsche đang có tại showroom
          </h1>

          <p className="max-w-[620px] text-[15px] leading-[1.7] text-[#63635E]">
            Mỗi xe đều kèm hồ sơ kỹ thuật đầy đủ, lịch sử bảo dưỡng và hỗ trợ
            đăng ký. Giá niêm yết đã bao gồm thuế trước bạ theo quy định.
          </p>
        </div>

        <div className="flex shrink-0 items-center gap-3 whitespace-nowrap self-end rounded-xl border border-[#ECECE9] bg-[#F1F1EF] px-[18px] py-1.5">
          <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#FBE9E9] text-[#AC0021]">
            <BadgeCheck className="h-5 w-5" strokeWidth={2.5} />
          </span>

          <div className="text-left">
            <div className="text-[14px] items-start font-bold">
              {xeLoc.length} xe phù hợp
            </div>

            <div className="text-[12px] text-[#8A8A85]">
              Cập nhật từ hệ thống quản lý showroom
            </div>
          </div>
        </div>
      </div>

      <div className=" my-6 flex w-full flex-wrap gap-2 rounded-[50px] bg-[#F1F1EF] p-1 max-[860px]:mx-5 max-[860px]:my-5">
        {BO_LOC.map((loc) => (
          <button
            key={loc}
            className={`
              cursor-pointer rounded-[50px] border-none px-4 py-1.5
              text-[13px] font-medium
              ${locDang === loc
                ? "bg-[#17171A] font-semibold text-white"
                : "bg-transparent text-[#4A4A46]"
              }
            `}
            onClick={() => setLocDang(loc)}
          >
            {loc}
          </button>
        ))}
      </div>

      {loi ? <p role="alert" className="text-sm text-red-700">{loi}</p> : null}
      {dangTai ? <p className="text-sm text-[#63635E]">Đang tải danh sách xe...</p> : null}
      {!dangTai && !loi && danhSachXe.length === 0 ? (
        <p className="text-sm text-[#63635E]">Hiện chưa có xe tại showroom.</p>
      ) : null}
      {!dangTai && !loi && danhSachXe.length > 0 && xeLoc.length === 0 ? (
        <p className="text-sm text-[#63635E]">Không có xe phù hợp với điều kiện tìm kiếm.</p>
      ) : null}

      {/* ===== CAROUSEL (tự chạy, đổi bộ lọc thì quay về xe đầu nhờ key) ===== */}
      {xeLoc.length > 0 ? (
        <CarCarousel
          key={`${locDang}|${tuKhoa}`}
          className="pb-16 pt-2 max-[860px]:pb-12"
        >
          <CarItem xeHienThi={xeLoc} />
        </CarCarousel>
      ) : null}
    </div>
  );
};