import {
	HashRouter,
	Routes,
	Route,
	Navigate
} from 'react-router';

import AdminLayout from './components/admin_layout';

import SnippetsList from './pages/snippet/snippets_list';
import SnippetEdit from './pages/snippet/snippet_edit';
import ComponentsList from './pages/component/components_list';
import ComponentEdit from './pages/component/component_edit';
import Settings from './pages/settings';


function App() {
	return (
		<HashRouter>
			<Routes>
				<Route element={<AdminLayout />}>
					{/* Default page */}
					<Route index element={
						<Navigate to="/snippets" replace />
					} />

					{/* Snippets */}
					<Route path="snippets">
						<Route index element={<SnippetsList />} />
						<Route
							path=":snippetId/edit"
							element={<SnippetEdit />}
						/>
					</Route>

					{/* Components */}
					<Route path="components">
						<Route index element={<ComponentsList />} />
						<Route
							path=":componentId/edit"
							element={<ComponentEdit />}
						/>
					</Route>

					{/* Settings */}
					<Route path="settings" element={<Settings />} />
				</Route>
			</Routes>
		</HashRouter>
	);
}

export default App;