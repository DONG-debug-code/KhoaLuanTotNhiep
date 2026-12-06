import React from 'react'
import { Link } from 'react-router-dom'

export const CarItem = ({ xeHienThi }) => {
    return (
        <>
            {xeHienThi.map((xe) => (
                <Link
                    to={`/xe-dang-ban/${xe.slug}`}
                    key={xe.slug}
                    className="group relative flex shrink-0 basis-full flex-col items-center text-center sm:basis-[calc((100%-16px)/1.5)] md:basis-[calc((100%-32px)/2.5)]"
                >
                    {/* Nền xám: chỉ hiện khi rê chuột, bắt đầu từ khoảng giữa thân xe */}
                    <span
                        aria-hidden="true"
                        className="absolute inset-x-0 bottom-0 top-[38%] bg-[#EFF0F2] opacity-0 transition-opacity duration-300 group-hover:opacity-100 group-focus-visible:opacity-100"
                    />

                    {/* Ảnh xe (mix-blend-multiply làm nền trắng của ảnh JPG hòa vào nền xám) */}
                    <div className="relative z-10 flex aspect-[16/9] w-full items-center justify-center px-6 pt-4">
                        <img
                            src={xe.anhGallery?.[0]}
                            alt={xe.ten}
                            className="max-h-full max-w-full object-contain mix-blend-multiply transition-transform duration-500 ease-out group-hover:scale-105"
                            onError={(e) => {
                                e.currentTarget.style.display = "none";
                            }}
                        />
                    </div>

                    {/* Tên + giá */}
                    <div className="relative z-10 px-4 pb-8 pt-3">
                        <div title={xe.ten} className="line-clamp-2 text-[24px] font-light leading-tight text-[#17171A]">
                            {xe.ten}
                        </div>
                        <div className="mt-1 text-[14px] text-[#17171A]">
                            Giá tiêu chuẩn: {xe.gia}*
                        </div>
                    </div>
                </Link>
            ))}
        </>
    )
}