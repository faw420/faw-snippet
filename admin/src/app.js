import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import Sidebar from './components/sidebar';


function App() {
    const menuItems = [
	{ id: 'snippets', label: 'Snippets' },
	{ id: 'components', label: 'Components' },
	{ id: 'settings', label: 'Settings' },
    ];
    const [snippets, setSnippets] = useState([]);
    const [loading, setLoading] = useState(true);
    const [currentPage, setCurrentPage] = useState('snippets');

    useEffect(() => {
        apiFetch({
            path: '/faw-snippet/v1/snippets',
        })
            .then((data) => {
                setSnippets(data);
            })
            .catch((error) => {
                console.error('Failed to load snippets:', error);
            })
            .finally(() => {
                setLoading(false);
            });
    }, []);

    if (loading) {
        return <p>Loading snippets...</p>;
    }

    return (
        <div>
            <h1>FAW Snippet</h1>

            {snippets.map((snippet) => (
                <div key={snippet.id}>
                    <h3>{snippet.name}</h3>
                    <p>Slug: {snippet.slug}</p>
                </div>
            ))}
            <Sidebar
                currentPage={currentPage}
                setCurrentPage={setCurrentPage}
            />
        </div>
    );
}

export default App;