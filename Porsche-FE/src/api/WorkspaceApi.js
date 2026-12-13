import axios from "axios";
import { apiClient, BASE_URL } from "./Authapi";

export async function askPorscheAI(message, { mode = "goi_do", history = [] } = {}) {
  const client = localStorage.getItem("nguoiDung") ? apiClient : axios;
  const { data } = await client.post(`${BASE_URL}/ai/ask`, { message, mode, history });
  const result = data?.data ?? data ?? {};
  return {
    answer: result.answer ?? "",
    sources: Array.isArray(result.sources) ? result.sources : [],
    web: Boolean(result.web),
  };
}

export async function getAIHistory() {
  const { data } = await apiClient.get("/khach-hang/ai/history");
  const history = data?.data?.data ?? data?.data;
  if (!Array.isArray(history)) {
    throw new Error("Dữ liệu lịch sử AI không hợp lệ.");
  }
  return history;
}

export async function clearAIHistory() {
  const { data } = await apiClient.delete("/khach-hang/ai/clear-history");
  return data;
}

export async function getWorkspaceData(role, path, params) {
  const { data } = await apiClient.get(`/${role}/${path}`, { params });
  return data?.data ?? data;
}

export function getStorageImageUrl(path) {
  if (!path) return "";
  if (/^(https?:)?\/\//i.test(path) || path.startsWith("data:")) return path;
  const origin = new URL(BASE_URL).origin;
  return `${origin}/storage/${String(path).trim().replace(/\\/g, "/").replace(/^\/+/, "").replace(/^storage\//, "")}`;
}

const inventoryPath = (type) => (type === "phu_tung" ? "phu-tung" : "xe");

export async function getInventory() {
  return getWorkspaceData("admin", "workspace/kho");
}

export async function saveInventoryItem(type, id, formData) {
  const path = id ? `/${inventoryPath(type)}/${id}` : `/${inventoryPath(type)}`;
  const { data } = await apiClient.post(`/admin/workspace/kho${path}`, formData);
  return data;
}

export async function deleteInventoryItem(type, id) {
  const { data } = await apiClient.post(`/admin/workspace/kho/${inventoryPath(type)}/${id}/xoa`);
  return data;
}

export async function adjustInventoryStock(type, id, payload) {
  const { data } = await apiClient.post(`/admin/workspace/kho/${inventoryPath(type)}/${id}/dieu-chinh`, payload);
  return data;
}

export async function getInventoryHistory(type, id) {
  return getWorkspaceData("admin", `workspace/kho/${inventoryPath(type)}/${id}/lich-su`);
}
export async function downloadRevenueReport(days) {
  const response = await apiClient.get("/admin/workspace/doanh-thu/xuat", { params: { ngay: days }, responseType: "blob" });
  const url = URL.createObjectURL(response.data);
  const link = document.createElement("a");
  link.href = url;
  link.download = `bao-cao-doanh-thu-${days}-ngay.csv`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

export function getWorkspaceAssetUrl(path) {
  if (!path) return "";
  try {
    return new URL(path, `${new URL(BASE_URL).origin}/`).toString();
  } catch {
    throw new Error("Đường dẫn ảnh hồ sơ không hợp lệ.");
  }
}

export async function postWorkspaceData(role, path, payload) {
  const { data } = await apiClient.post(`/${role}/${path}`, payload);
  return data;
}

export async function deleteWorkspaceData(role, path) {
  const { data } = await apiClient.delete(`/${role}/${path}`);
  return data;
}

export async function createCustomerVehicle(payload) {
  const { data } = await apiClient.post("/khach-hang/xe", payload);
  return data;
}

export async function updateCustomerVehicle(id, payload) {
  const { data } = await apiClient.put(`/khach-hang/xe/${id}`, payload);
  return data;
}

export async function deleteCustomerVehicle(id) {
  const { data } = await apiClient.delete(`/khach-hang/xe/${id}`);
  return data;
}

export async function getOrderDetail(orderId, role = "khach-hang") {
  const { data } = await apiClient.get(`/${role}/don-hang/${orderId}/chi-tiet`);
  return data?.data;
}

export async function downloadOrderInvoicePdf(orderId, fileName, role = "khach-hang") {
  const response = await apiClient.get(`/${role}/don-hang/${orderId}/pdf`, { responseType: "blob" });
  const url = URL.createObjectURL(response.data);
  const link = document.createElement("a");
  link.href = url;
  link.download = `${fileName || `don-hang-${orderId}`}.pdf`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

export async function updateWorkspaceProfile(role, payload) {
  return postWorkspaceData(role, "profile/update", payload);
}

export async function uploadWorkspaceAvatar(role, file) {
  const payload = new FormData();
  payload.append("avatar", file);
  const { data } = await apiClient.post(`/${role}/profile/update-avatar`, payload);
  return data;
}

export async function changeWorkspacePassword(role, payload) {
  return postWorkspaceData(role, "profile/change-password", payload);
}
