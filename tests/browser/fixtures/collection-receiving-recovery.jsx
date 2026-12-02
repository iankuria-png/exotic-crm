import React, { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '../../../resources/js/components/ToastProvider';
import { MediaUploadProvider } from '../../../resources/js/components/MediaUploadProvider';
import MainLayout from '../../../resources/js/layouts/MainLayout';
import CollectionWorkspace from '../../../resources/js/components/collections/CollectionWorkspace';
import '../../../resources/css/app.css';
function Workspace() { const [market, setMarket] = useState('5'); return <div className="p-4 sm:p-6"><p className="mb-3 text-xs text-slate-500">Labelled fixture · receiving recovery</p><CollectionWorkspace platformId={market} onPlatformChange={setMarket} platformOptions={[{platform_id:5,name:'Uganda'}, {platform_id:6,name:'TZ'}]} /></div>; }
createRoot(document.getElementById('fixture')).render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><ToastProvider><MediaUploadProvider><BrowserRouter><Routes><Route element={<MainLayout />}><Route path="*" element={<Workspace />} /></Route></Routes></BrowserRouter></MediaUploadProvider></ToastProvider></QueryClientProvider>);
