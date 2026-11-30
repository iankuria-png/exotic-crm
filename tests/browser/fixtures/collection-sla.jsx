import React, { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import CollectionWorkspace from '../../../resources/js/components/collections/CollectionWorkspace';
function Fixture() {
    const [platform, setPlatform] = useState('');
    return <main className="mx-auto max-w-screen-2xl p-4"><CollectionWorkspace platformId={platform} onPlatformChange={setPlatform} platformOptions={[{ platform_id: 5, name: 'Uganda', country: 'Uganda' }]} /></main>;
}
createRoot(document.getElementById('fixture')).render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><BrowserRouter><Fixture /></BrowserRouter></QueryClientProvider>);
