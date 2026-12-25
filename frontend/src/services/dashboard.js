import http from './http'

// All endpoints are scoped server-side to the authenticated user's restaurant.

export async function getOverview() {
  const { data } = await http.get('/dashboard/overview')
  return data.data
}

export async function getRestaurant() {
  const { data } = await http.get('/dashboard/restaurant')
  return data.data
}

export async function updateRestaurant(payload) {
  const { data } = await http.put('/dashboard/restaurant', payload)
  return data.data
}

export async function getSettings() {
  const { data } = await http.get('/dashboard/settings')
  return data.data
}

export async function updateSettings(payload) {
  const { data } = await http.put('/dashboard/settings', payload)
  return data.data
}

// Logo + cover photo. Both return the updated restaurant profile.

export async function uploadRestaurantImage(type, file) {
  const form = new FormData()
  form.append('type', type)
  form.append('image', file)
  const { data } = await http.post('/dashboard/restaurant/image', form, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
  return data.data
}

export async function deleteRestaurantImage(type) {
  const { data } = await http.delete(`/dashboard/restaurant/image/${type}`)
  return data.data
}

// The restaurant's own design for its customer-facing menu. Responses carry
// both the saved theme and the presets to choose from.

export async function getMenuTheme() {
  const { data } = await http.get('/dashboard/menu-theme')
  return data.data
}

export async function updateMenuTheme(payload) {
  const { data } = await http.put('/dashboard/menu-theme', payload)
  return data.data
}

export async function resetMenuTheme() {
  const { data } = await http.delete('/dashboard/menu-theme')
  return data.data
}

export async function getBusinessHours() {
  const { data } = await http.get('/dashboard/business-hours')
  return data.data
}

export async function updateBusinessHours(hours) {
  const { data } = await http.put('/dashboard/business-hours', { hours })
  return data.data
}

export async function getSpecialHours() {
  const { data } = await http.get('/dashboard/special-hours')
  return data.data
}

export async function updateSpecialHours(specialHours) {
  const { data } = await http.put('/dashboard/special-hours', { special_hours: specialHours })
  return data.data
}

export async function getCategories() {
  const { data } = await http.get('/dashboard/categories')
  return data.data
}

/** The platform's category catalog (active options, named in the current language). */
export async function getCategoryPresets() {
  const { data } = await http.get('/dashboard/category-presets')
  return data.data
}

export async function createCategory(payload) {
  const { data } = await http.post('/dashboard/categories', payload)
  return data.data
}

export async function updateCategory(id, payload) {
  const { data } = await http.put(`/dashboard/categories/${id}`, payload)
  return data.data
}

export async function deleteCategory(id) {
  await http.delete(`/dashboard/categories/${id}`)
}

export async function getProducts(categoryId) {
  const { data } = await http.get('/dashboard/products', {
    params: categoryId ? { category_id: categoryId } : {},
  })
  return data.data
}

export async function createProduct(payload) {
  const { data } = await http.post('/dashboard/products', payload)
  return data.data
}

export async function updateProduct(id, payload) {
  const { data } = await http.put(`/dashboard/products/${id}`, payload)
  return data.data
}

/**
 * Update many products' stock at once. Each item is { id } plus
 * `stock_quantity` (the new count, null = stop counting) and/or `add`
 * (a delivery, put on top of what is left).
 */
export async function updateStock(items) {
  const { data } = await http.put('/dashboard/products/stock', { items })
  return data.data
}

/** Dishes a board ('kitchen' | 'bar') can mark sold out: [{ id, name, category_id, category, sold_out_today }]. */
export async function getSoldOutList(board) {
  const { data } = await http.get('/dashboard/sold-out', { params: { board } })
  return data.data
}

/** Take a dish off the menu until the next morning, or put it back now. */
export async function setSoldOut(id, soldOut) {
  const { data } = await http.patch(`/dashboard/products/${id}/sold-out`, { sold_out: soldOut })
  return data.data
}

/** Products that are low or out of stock: [{ id, name, quantity, status }]. */
export async function getStockAlerts() {
  const { data } = await http.get('/dashboard/stock-alerts')
  return data.data
}

export async function deleteProduct(id) {
  await http.delete(`/dashboard/products/${id}`)
}

export async function uploadCategoryImage(categoryId, file) {
  const form = new FormData()
  form.append('image', file)
  const { data } = await http.post(`/dashboard/categories/${categoryId}/image`, form, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
  return data.data
}

export async function deleteCategoryImage(categoryId) {
  const { data } = await http.delete(`/dashboard/categories/${categoryId}/image`)
  return data.data
}

export async function deleteProductImage(imageId) {
  await http.delete(`/dashboard/product-images/${imageId}`)
}

export async function uploadProductImage(productId, file) {
  const form = new FormData()
  form.append('image', file)
  const { data } = await http.post(`/dashboard/products/${productId}/images`, form, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
  return data.data
}

/** Guest reviews, newest first. params: { product_id?, rating?, page? }. Returns { reviews, meta }. */
export async function getReviews(params = {}) {
  const { data } = await http.get('/dashboard/reviews', { params })
  return data.data
}

export async function deleteReview(id) {
  await http.delete(`/dashboard/reviews/${id}`)
}

// Getting-started checklist on the overview.
export async function getOnboarding() {
  const { data } = await http.get('/dashboard/onboarding')
  return data.data
}

// step: 'qr_printed' | 'dismissed'
export async function markOnboarding(step) {
  const { data } = await http.post(`/dashboard/onboarding/${step}`)
  return data.data
}

// "Start with an example menu": six categories and twelve dishes to try out.
export async function addSampleMenu() {
  const { data } = await http.post('/dashboard/onboarding/sample-menu')
  return data.data
}

export async function removeSampleMenu() {
  const { data } = await http.delete('/dashboard/onboarding/sample-menu')
  return data.data
}
