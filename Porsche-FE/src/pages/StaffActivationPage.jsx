import { useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { LockKeyhole, ShieldCheck } from "lucide-react";
import { apiClient, getApiErrorMessage } from "../api/Authapi";
import { AuthError, AuthField, AuthLayout, AuthSubmit } from "../components/auth/AuthLayout";

export default function StaffActivationPage() {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const token = searchParams.get("token") || "";
  const purpose = searchParams.get("purpose") || "activation";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [complete, setComplete] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError("");
    if (!token || !["activation", "password_reset"].includes(purpose)) {
      setError("Liên kết không hợp lệ hoặc đã hết hạn.");
      return;
    }

    setBusy(true);
    try {
      await apiClient.post("/staff/activate", {
        token,
        purpose,
        password,
        password_confirmation: confirmation,
      });
      setComplete(true);
    } catch (requestError) {
      setError(getApiErrorMessage(requestError, "Không thể hoàn tất yêu cầu. Vui lòng thử lại."));
    } finally {
      setBusy(false);
    }
  };

  const isActivation = purpose === "activation";

  if (complete) {
    return (
      <AuthLayout
        eyebrow={isActivation ? "Kích hoạt tài khoản" : "Đặt lại mật khẩu"}
        title={isActivation ? "Tài khoản đã sẵn sàng" : "Đã cập nhật mật khẩu"}
        description={isActivation ? "Bạn có thể đăng nhập bằng email nhân viên và mật khẩu vừa tạo." : "Hãy đăng nhập bằng mật khẩu mới."}
      >
        <AuthSubmit onClick={() => navigate("/dang-nhap", { replace: true })}>
          <ShieldCheck className="h-4 w-4" />
          Đi tới đăng nhập
        </AuthSubmit>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      eyebrow={isActivation ? "Kích hoạt tài khoản" : "Đặt lại mật khẩu"}
      title={isActivation ? "Tự tạo mật khẩu" : "Tạo mật khẩu mới"}
      description="Mật khẩu phải có ít nhất 10 ký tự. Liên kết chỉ dùng được một lần và hết hạn sau 24 giờ."
    >
      <AuthError>{error}</AuthError>
      <form onSubmit={submit} className="flex flex-col gap-[15px]">
        <AuthField
          label="Mật khẩu mới"
          icon={LockKeyhole}
          type="password"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          autoComplete="new-password"
          minLength={10}
          required
        />
        <AuthField
          label="Nhập lại mật khẩu"
          icon={LockKeyhole}
          type="password"
          value={confirmation}
          onChange={(event) => setConfirmation(event.target.value)}
          autoComplete="new-password"
          minLength={10}
          required
        />
        <AuthSubmit disabled={busy || !token}>
          {busy ? "Đang lưu..." : isActivation ? "Kích hoạt tài khoản" : "Cập nhật mật khẩu"}
        </AuthSubmit>
      </form>
      <p className="mt-4 text-sm text-[#666970]">
        Liên kết không dùng được?{" "}
        <Link to="/dang-nhap" className="font-semibold text-[#AC0021] hover:underline">Đăng nhập</Link>
      </p>
    </AuthLayout>
  );
}
