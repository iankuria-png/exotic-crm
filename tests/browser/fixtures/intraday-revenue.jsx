import React from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import IntradayRevenueReport from '../../../resources/js/components/reports/IntradayRevenueReport';
createRoot(document.getElementById('fixture')).render(<QueryClientProvider client={new QueryClient({defaultOptions:{queries:{retry:false}}})}><main className="mx-auto max-w-screen-2xl p-4"><IntradayRevenueReport platforms={[{platform_id:1,platform_name:'Kenya',country:'Kenya'},{platform_id:5,platform_name:'Uganda',country:'Uganda'}]}/></main></QueryClientProvider>);
