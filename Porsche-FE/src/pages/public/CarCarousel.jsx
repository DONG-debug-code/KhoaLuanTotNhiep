import { Children, useEffect, useRef, useState } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";

const KHOANG_CACH = 16; // px, phải khớp với gap-4 của track

/**
 * Bọc các thẻ con trong một hàng trượt ngang, tự động chuyển xe.
 * - tuChay: thời gian chờ giữa 2 lần chuyển (ms). Truyền 0 để tắt tự chạy.
 * Mỗi thẻ con cần tự đặt chiều rộng, ví dụ:
 * "shrink-0 basis-full sm:basis-[calc((100%-16px)/1.5)] md:basis-[calc((100%-32px)/2.5)]"
 */
export const CarCarousel = ({ children, className = "", tuChay = 3500 }) => {
    const viewportRef = useRef(null);
    const trackRef = useRef(null);
    const chamTay = useRef(null);
    const [offset, setOffset] = useState(0);
    const [offsetToiDa, setOffsetToiDa] = useState(0);
    const [tamDung, setTamDung] = useState(false); // rê chuột / chạm tay thì dừng
    const soThe = Children.count(children);

    // Danh sách đổi thì quay về thẻ đầu
    useEffect(() => {
        setOffset(0);
    }, [soThe]);

    // Tính lại giới hạn trượt khi số thẻ đổi hoặc đổi kích thước cửa sổ
    useEffect(() => {
        const tinhLai = () => {
            const viewport = viewportRef.current;
            const track = trackRef.current;
            if (!viewport || !track) return;
            const toiDa = Math.max(0, track.scrollWidth - viewport.clientWidth);
            setOffsetToiDa(toiDa);
            setOffset((cu) => Math.min(cu, toiDa));
        };
        tinhLai();
        window.addEventListener("resize", tinhLai);
        return () => window.removeEventListener("resize", tinhLai);
    }, [soThe]);

    const buocTruot = () => {
        const theDau = trackRef.current?.firstElementChild;
        return theDau ? theDau.offsetWidth + KHOANG_CACH : 0;
    };
    const truotTiep = () => setOffset((cu) => Math.min(cu + buocTruot(), offsetToiDa));
    const truotTruoc = () => setOffset((cu) => Math.max(cu - buocTruot(), 0));

    // ===== Tự động chuyển =====
    // Mỗi lần offset đổi (kể cả khi người dùng bấm nút) thì đếm lại từ đầu.
    useEffect(() => {
        if (!tuChay || tamDung || offsetToiDa <= 0) return;

        const timer = setTimeout(() => {
            setOffset((cu) => (cu >= offsetToiDa - 1 ? 0 : Math.min(cu + buocTruot(), offsetToiDa)));
        }, tuChay);

        return () => clearTimeout(timer);
    }, [offset, offsetToiDa, tamDung, tuChay]);
    // Vuốt trên điện thoại
    const batDauChamTay = (e) => {
        chamTay.current = e.touches[0].clientX;
        setTamDung(true);
    };
    const ketThucChamTay = (e) => {
        if (chamTay.current !== null) {
            const dx = e.changedTouches[0].clientX - chamTay.current;
            chamTay.current = null;
            if (dx < -50) truotTiep();
            else if (dx > 50) truotTruoc();
        }
        setTamDung(false);
    };

    const nutClass =
        "absolute top-1/2 z-10 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full border border-[#DCDCD7] bg-white shadow-md transition hover:bg-[#17171A] hover:text-white disabled:pointer-events-none disabled:opacity-30";

    return (
        <div
            className={`relative ${className}`}
            onMouseEnter={() => setTamDung(true)}
            onMouseLeave={() => setTamDung(false)}
        >
            <button
                type="button"
                aria-label="Xe trước"
                onClick={truotTruoc}
                disabled={offset <= 0}
                className={`${nutClass} left-2`}
            >
                <ChevronLeft className="h-6 w-6" />
            </button>

            <div
                ref={viewportRef}
                className="overflow-hidden py-2"
                onTouchStart={batDauChamTay}
                onTouchEnd={ketThucChamTay}
            >
                <div
                    ref={trackRef}
                    className="flex gap-4 transition-transform duration-500 ease-out will-change-transform"
                    style={{ transform: `translateX(-${offset}px)` }}
                >
                    {children}
                </div>
            </div>

            <button
                type="button"
                aria-label="Xe tiếp theo"
                onClick={truotTiep}
                disabled={offset >= offsetToiDa - 1}
                className={`${nutClass} right-2`}
            >
                <ChevronRight className="h-6 w-6" />
            </button>
        </div>
    );
};