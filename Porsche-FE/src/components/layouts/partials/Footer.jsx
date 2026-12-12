import { Link } from "react-router-dom";
import { FaFacebookF, FaInstagram, FaPinterestP, FaYoutube, FaLinkedinIn } from "react-icons/fa";
import { FaXTwitter } from "react-icons/fa6";
import logoPorsche from "../../../assets/img/porsche-logo.png";

const CUM_LIEN_KET = [
    {
        tieuDe: "Locations & Contacts",
        links: [{ ten: "Get in touch", duongDan: "/#dang-ky-lai-thu" }],
    },
    {
        tieuDe: "Company",
        links: [
            { ten: "Career", duongDan: "#" },
            { ten: "Global Partnership Council", duongDan: "#" },
            { ten: "Compliance", duongDan: "#" },
            { ten: "Sustainability", duongDan: "#" },
            { ten: "Newsroom & Press", duongDan: "#" },
        ],
    },
    {
        tieuDe: "Porsche on the web",
        links: [
            { ten: "Porsche Homepage", duongDan: "https://www.porsche.com" },
            { ten: "Porsche Configurator", duongDan: "https://configurator.porsche.com" },
            { ten: "Find New and Pre-owned Vehicles", duongDan: "/#xe-dang-ban" },
        ],
    },
];

const MANG_XA_HOI = [
    { Icon: FaFacebookF, ten: "Facebook", href: "#" },
    { Icon: FaInstagram, ten: "Instagram", href: "#" },
    { Icon: FaPinterestP, ten: "Pinterest", href: "#" },
    { Icon: FaYoutube, ten: "YouTube", href: "#" },
    { Icon: FaXTwitter, ten: "X", href: "#" },
    { Icon: FaLinkedinIn, ten: "LinkedIn", href: "#" },
];

const LINK_PHAP_LY = [
    "Legal Notice.",
    "Privacy Policy.",
    "Cookie Policy.",
    "Open Source Software Notice.",
    "Whistleblower System.",
];

function LienKet({ link }) {
    const className = "block py-[10px] text-[16px] text-white hover:text-[#d5d6d9]";
    const noiBo = link.duongDan.startsWith("/");

    return noiBo ? (
        <Link to={link.duongDan} className={className}>
            {link.ten}
        </Link>
    ) : (
        <a href={link.duongDan} className={className}>
            {link.ten}
        </a>
    );
}

export default function Footer() {
    return (
        <footer className="bg-[#010205] px-[1.3rem] pb-8 pt-10 text-white md:px-[calc(12%-30px)]">
            {/* Region / Language */}
            <div className="mb-14">
                <div className="mb-4 text-sm text-[#d5d6d9]">Current Region / Language</div>
                <div className="flex items-center gap-4">
                    <span className="flex h-[35px] w-[35px] items-center justify-center rounded-full border border-[#555] bg-[#e3001b] text-[15px] leading-none text-[#ffde00]">
                        ★
                    </span>
                    <span className="text-base">Vietnam / English</span>
                    <a href="#" className="text-base underline underline-offset-2">
                        Change
                    </a>
                </div>
            </div>

            {/* 3 cột liên kết */}
            <div className="mb-16 grid grid-cols-1 gap-10 md:grid-cols-3">
                {CUM_LIEN_KET.map((cum) => (
                    <div key={cum.tieuDe}>
                        <div className="mb-3 text-sm text-[#d5d6d9]">{cum.tieuDe}</div>
                        <div className="flex flex-col">
                            {cum.links.map((link) => (
                                <LienKet key={link.ten} link={link} />
                            ))}
                        </div>
                    </div>
                ))}
            </div>

            {/* Social */}
            <div className="mb-14 flex items-center gap-[30px]">
                {MANG_XA_HOI.map(({ Icon, ten, href }) => (
                    <a
                        key={ten}
                        href={href}
                        aria-label={ten}
                        className="flex h-[42px] w-[42px] items-center justify-center text-white hover:text-[#d5d6d9]"
                    >
                        <Icon className="h-[18px] w-[18px]" />
                    </a>
                ))}
            </div>

            {/* Copyright + pháp lý */}
            <div className="text-[#d5d6d9]">
                <p className="mb-3 text-base">© 2026 Porsche Asia Pacific Pte Ltd.</p>

                <div className="mb-5 flex flex-wrap gap-x-1.5 gap-y-1 text-base">
                    {LINK_PHAP_LY.map((ten) => (
                        <a key={ten} href="#" className="underline underline-offset-2 hover:text-white">
                            {ten}
                        </a>
                    ))}
                </div>

                <p className="text-sm">
                    Porsche Connect is available in Singapore, Malaysia and New Zealand.
                </p>
            </div>

            {/* Logo PORSCHE giữa đáy */}
            <div className="mt-20 flex justify-center">
                <img
                    src={logoPorsche}
                    alt="Porsche"
                    className="w-[250px] max-w-full"
                />
            </div>
        </footer>
    );
}