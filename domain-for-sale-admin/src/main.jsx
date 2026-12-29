import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'

createRoot(document.getElementById('domain_for_sale_offers')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
